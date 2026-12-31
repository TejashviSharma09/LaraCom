<?php

namespace App\Services\Database;

use App\Exceptions\InvalidCart;
use App\Services\MinorMoney;
use Illuminate\Database\Connection;
use PDO;
use RuntimeException;

final class Phase2SchemaAudit
{
    // Fixed legacy projection: additive columns in subsequent tasks do not change these hashes.
    private const LEGACY = [
        'products' => ['id', 'title', 'description', 'image', 'price', 'created_at', 'updated_at'],
        'orders' => ['id', 'first_name', 'last_name', 'email', 'user_id', 'status', 'currency',
            'total_minor', 'shipping_address', 'checkout_key', 'checkout_fingerprint', 'created_at', 'updated_at'],
        'order_items' => ['id', 'order_id', 'product_id', 'product_title', 'price', 'unit_price_minor',
            'quantity', 'created_at', 'updated_at'],
    ];

    public static function defaultSku(int $productId): string
    {
        if ($productId < 1) {
            throw new RuntimeException('Product ID must be positive.');
        }

        return 'LEGACY-P'.$productId;
    }

    /** Run on a quiescent, private copy; no DDL, writes, or raw customer records are emitted. */
    public function inspect(Connection $db): array
    {
        $schema = $db->getSchemaBuilder();
        $driver = $db->getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Only MySQL and SQLite snapshots are supported.');
        }

        $inventory = [];
        foreach (['migrations', 'users', 'roles', 'permissions', 'role_permission', 'social_accounts',
            'products', 'orders', 'order_items', 'product_variants', 'brands', 'categories', 'category_product', 'attributes', 'attribute_options', 'variant_options', 'product_media', 'product_translations', 'category_translations', 'inventories', 'inventory_movements', 'reservations', 'carts', 'cart_items', 'addresses', 'coupons'] as $table) {
            if (! $schema->hasTable($table)) {
                if (! in_array($table, ['migrations','users','roles','permissions','role_permission','social_accounts','products','orders','order_items'], true)) {
                    continue;
                }
                throw new RuntimeException('Baseline table is missing: '.$table);
            }
            $inventory[$table] = [
                'count' => $db->table($table)->count(),
                'columns' => array_map(
                    fn (array $column) => array_intersect_key($column, array_flip(['name', 'type', 'type_name', 'nullable', 'auto_increment'])),
                    $schema->getColumns($table),
                ),
                'indexes' => $schema->getIndexes($table),
                'foreign_keys' => $schema->getForeignKeys($table),
            ];
        }

        $snapshots = [];
        foreach (self::LEGACY as $table => $columns) {
            if (! $schema->hasColumns($table, $columns)) {
                throw new RuntimeException('Phase 1 baseline columns are missing: '.$table);
            }
            $hash = hash_init('sha256');
            $count = 0;
            $db->table($table)->select($columns)->chunkById(500, function ($rows) use ($columns, &$count, $hash): void {
                foreach ($rows as $row) {
                    // Preserve ordered columns, distinguish null, normalize PDO integer/string differences.
                    $values = array_map(fn ($column) => $row->$column === null ? null : (string) $row->$column, $columns);
                    hash_update($hash, json_encode($values, JSON_THROW_ON_ERROR)."\n");
                    $count++;
                }
            });
            $snapshots[$table] = ['count' => $count, 'sha256' => hash_final($hash)];
        }

        $mappingHash = hash_init('sha256');
        $invalidPrices = 0;
        $collisions = 0;
        $hasVariants = isset($inventory['product_variants']);
        if ($hasVariants && ! $schema->hasColumn('product_variants', 'sku')) {
            throw new RuntimeException('Existing product_variants table lacks the planned sku column.');
        }

        $hasFullVariantSchema = $hasVariants && $schema->hasColumns('product_variants', ['product_id','fingerprint','price_minor','currency']);
        $db->table('products')->select(['id', 'price'])->chunkById(500, function ($rows) use ($db, $hasVariants, $hasFullVariantSchema, &$invalidPrices, &$collisions, $mappingHash): void {
            $skus = [];
            $expected = [];
            foreach ($rows as $row) {
                $sku = self::defaultSku((int) $row->id);
                $skus[] = strtolower($sku);
                try {
                    $minor = MinorMoney::fromDecimal((string) $row->price);
                } catch (InvalidCart) {
                    $invalidPrices++;
                    $minor = null;
                }
                $expected[strtolower($sku)] = [$sku, (int)$row->id, $minor];
                hash_update($mappingHash, json_encode([(string) $row->id, $sku, $minor], JSON_THROW_ON_ERROR)."\n");
            }
            if ($hasVariants) {
                $matches = $db->table('product_variants')->whereIn($db->raw('LOWER(sku)'), $skus)->get();
                foreach ($matches as $match) {
                    [$sku,$id,$minor] = $expected[strtolower($match->sku)];
                    if (! $hasFullVariantSchema || $match->sku !== $sku || (int)$match->product_id !== $id
                        || $match->fingerprint !== \App\Actions\Catalog\DefaultVariant::fingerprint()
                        || $minor === null || (int)$match->price_minor !== $minor || $match->currency !== 'USD') {
                        $collisions++;
                    }
                }
            }
        });

        $pending = fn () => $db->table('orders')->where('status', 'pending_payment');
        $pendingItems = fn () => $db->table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.status', 'pending_payment');
        $validLine = 'i.quantity BETWEEN 1 AND 20 AND i.unit_price_minor BETWEEN 1 AND 99999999';
        $totals = $db->table('order_items as i')->select('i.order_id')
            ->selectRaw("SUM(CASE WHEN {$validLine} THEN i.quantity * i.unit_price_minor ELSE 0 END) AS line_total")
            ->selectRaw('COUNT(*) AS line_count')->groupBy('i.order_id');
        $mismatches = $pending()->leftJoinSub($totals, 't', 'orders.id', '=', 't.order_id')
            ->where(fn ($q) => $q->whereNull('t.line_count')->orWhere('t.line_count', '>', 50)
                ->orWhereNull('orders.total_minor')->orWhereColumn('orders.total_minor', '!=', 't.line_total'))->count();

        $orphans = [];
        foreach ([
            ['orders', 'user_id', 'users'],
            ['order_items', 'order_id', 'orders'],
            ['order_items', 'product_id', 'products'],
        ] as [$child, $key, $parent]) {
            $orphans[$child.'.'.$key] = $db->table($child.' as c')->leftJoin($parent.' as p', 'c.'.$key, '=', 'p.id')
                ->whereNotNull('c.'.$key)->whereNull('p.id')->count();
        }
        $duplicateKeys = $db->table('orders')->select('user_id', 'checkout_key')->whereNotNull('user_id')
            ->whereNotNull('checkout_key')->groupBy('user_id', 'checkout_key')->havingRaw('COUNT(*) > 1');
        $foreignKeysEnabled = $driver === 'sqlite'
            ? (int) $db->selectOne('PRAGMA foreign_keys')->foreign_keys === 1
            : (int) $db->selectOne('SELECT @@SESSION.foreign_key_checks AS enabled')->enabled === 1;

        $missingConstraints = [];
        foreach ([
            ['users', ['email']], ['roles', ['name']], ['roles', ['system_key']],
            ['permissions', ['name']], ['role_permission', ['role_id', 'permission_id']],
            ['social_accounts', ['provider', 'provider_subject']], ['social_accounts', ['user_id', 'provider']],
            ['orders', ['user_id', 'checkout_key']],
        ] as [$table, $columns]) {
            if (! collect($inventory[$table]['indexes'])->contains(fn ($index) =>
                $index['unique'] && $index['columns'] === $columns)) {
                $missingConstraints[] = $table.':unique('.implode(',', $columns).')';
            }
        }
        foreach ([
            ['users', 'role_id', 'roles'], ['role_permission', 'role_id', 'roles'],
            ['role_permission', 'permission_id', 'permissions'], ['social_accounts', 'user_id', 'users'],
            ['orders', 'user_id', 'users'], ['order_items', 'order_id', 'orders'],
            ['order_items', 'product_id', 'products'],
        ] as [$table, $column, $parent]) {
            if (! collect($inventory[$table]['foreign_keys'])->contains(fn ($fk) =>
                $fk['columns'] === [$column] && $fk['foreign_table'] === $parent && $fk['foreign_columns'] === ['id'])) {
                $missingConstraints[] = $table.':fk('.$column.')';
            }
        }

        $blockers = [
            'missing_baseline_constraints' => count($missingConstraints),
            'invalid_product_prices' => $invalidPrices,
            'reserved_sku_collisions' => $collisions,
            'orphan_references' => array_sum($orphans),
            'duplicate_checkout_keys' => $db->query()->fromSub($duplicateKeys, 'duplicates')->count(),
            'foreign_keys_disabled' => $foreignKeysEnabled ? 0 : 1,
            'non_usd_catalog_config' => config('checkout.currency') === 'USD' ? 0 : 1,
            'paid_orders_require_external_reconciliation' => $db->table('orders')->where('status', 'paid')->count(),
            'unknown_order_status' => $db->table('orders')->whereNotIn('status', ['legacy_unverified', 'pending_payment', 'paid'])->count(),
            'pending_missing_metadata' => $pending()->where(fn ($q) => $q->whereNull('user_id')
                ->orWhereNull('checkout_key')->orWhereNull('checkout_fingerprint')->orWhereNull('shipping_address')
                ->orWhereNull('currency')->orWhere('currency', '!=', 'USD'))->count(),
            'pending_invalid_lines' => $pendingItems()->where(fn ($q) => $q->whereNull('i.unit_price_minor')
                ->orWhere('i.unit_price_minor', '<', 1)->orWhere('i.unit_price_minor', '>', 99999999)
                ->orWhere('i.quantity', '<', 1)->orWhere('i.quantity', '>', 20))->count(),
            'pending_total_or_line_count_mismatch' => $mismatches,
        ];

        return [
            'driver' => $driver,
            'server_version' => $db->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION),
            'foreign_keys_enabled' => $foreignKeysEnabled,
            'migrations_applied' => $db->table('migrations')->orderBy('id')->pluck('migration')->all(),
            'schema' => $inventory,
            'legacy_snapshots' => $snapshots,
            'dry_run' => [
                'candidate_products' => $snapshots['products']['count'],
                'mapping_sha256' => hash_final($mappingHash),
                'sku_pattern' => 'LEGACY-P{id}',
                'variants_written' => 0,
                'stock_state' => 'unknown; no inventory inferred',
            ],
            'review_counts' => [
                'legacy_unverified_orders' => $db->table('orders')->where('status', 'legacy_unverified')->count(),
                'legacy_without_owner' => $db->table('orders')->where('status', 'legacy_unverified')->whereNull('user_id')->count(),
                'items_without_product' => $db->table('order_items')->whereNull('product_id')->count(),
                'pending_items_without_product' => $pendingItems()->whereNull('i.product_id')->count(),
                'items_without_minor_price' => $db->table('order_items')->whereNull('unit_price_minor')->count(),
                'orphans_by_reference' => $orphans,
            ],
            'missing_baseline_constraints' => $missingConstraints,
            'blockers' => $blockers,
            'ready_for_manual_backfill_review' => array_sum($blockers) === 0,
        ];
    }
}
