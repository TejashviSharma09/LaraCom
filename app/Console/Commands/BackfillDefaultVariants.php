<?php
namespace App\Console\Commands;

use App\Actions\Catalog\DefaultVariant;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Database\Phase2SchemaAudit;
use App\Services\MinorMoney;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class BackfillDefaultVariants extends Command
{
    protected $signature = 'laracom:backfill-default-variants {--apply : Write approved defaults} {--confirm : Confirm backup and quiescent database}';
    protected $description = 'Preview or backfill stable default variant IDs; never create stock or rewrite orders';

    public function handle(DefaultVariant $action): int
    {
        if ($this->option('apply') && ! $this->option('confirm')) {
            $this->error('Apply requires --confirm after backup and review.');
            return self::FAILURE;
        }
        $counts = ['candidate' => 0, 'existing' => 0, 'created' => 0, 'blocked' => 0];
        // Preflight every candidate before doing any writes.
        Product::query()->orderBy('id')->chunkById(200, function ($rows) use (&$counts): void {
            foreach ($rows as $product) {
                $counts['candidate']++;
                try {
                    $minor = MinorMoney::fromDecimal((string) $product->price);
                    $sku = Phase2SchemaAudit::defaultSku($product->id);
                    $existing = ProductVariant::query()->whereRaw('LOWER(sku) = ?', [strtolower($sku)])->first();
                    if ($existing && ($existing->sku !== $sku || (int) $existing->product_id !== (int) $product->id
                        || $existing->fingerprint !== DefaultVariant::fingerprint() || $existing->currency !== 'USD' || $existing->price_minor !== $minor)) {
                        $counts['blocked']++;
                    } elseif ($existing) {
                        $counts['existing']++;
                    } elseif ($product->variants()->where('fingerprint', DefaultVariant::fingerprint())->exists()) {
                        $counts['blocked']++;
                    }
                } catch (Throwable) { $counts['blocked']++; }
            }
        });
        if ($counts['blocked'] === 0 && $this->option('apply')) {
            try {
                Product::query()->orderBy('id')->chunkById(200, function ($rows) use ($action, &$counts): void {
                    foreach ($rows as $row) {
                        DB::transaction(function () use ($action, $row, &$counts): void {
                            $product = Product::query()->lockForUpdate()->findOrFail($row->id);
                            $variant = $action->ensure($product);
                            if ($variant->wasRecentlyCreated) { $counts['created']++; }
                        }, 3);
                    }
                });
            } catch (Throwable) {
                $counts['blocked']++;
                $this->warn('Stopped; already committed rows remain. Reconcile and rerun.');
            }
        }
        $this->line(json_encode($counts, JSON_THROW_ON_ERROR));
        return $counts['blocked'] ? self::FAILURE : self::SUCCESS;
    }
}
