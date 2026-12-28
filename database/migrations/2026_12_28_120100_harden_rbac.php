<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ambiguous identities must be investigated, not merged automatically.
        foreach (['roles', 'permissions'] as $table) {
            $duplicates = DB::table($table)->pluck('name')
                ->groupBy(fn ($name) => mb_strtolower(trim($name)))
                ->filter(fn ($group) => $group->count() > 1);
            if ($duplicates->isNotEmpty()) {
                throw new RuntimeException("Duplicate {$table} names. Resolve these before migrating RBAC.");
            }
        }

        // Duplicate pivot rows have identical meaning; keep the earliest one.
        $duplicates = DB::table('role_permission')->select('role_id', 'permission_id')
            ->selectRaw('MIN(id) AS keep_id')
            ->groupBy('role_id', 'permission_id')->havingRaw('COUNT(*) > 1')->get();
        foreach ($duplicates as $row) {
            DB::table('role_permission')->where('role_id', $row->role_id)
                ->where('permission_id', $row->permission_id)->where('id', '!=', $row->keep_id)->delete();
        }

        Schema::table('roles', function (Blueprint $table): void {
            $table->string('system_key', 32)->nullable()->unique();
            $table->unique('name');
        });
        Schema::table('permissions', fn (Blueprint $table) => $table->unique('name'));
        Schema::table('role_permission', fn (Blueprint $table) => $table->unique(['role_id', 'permission_id']));

        foreach (['admin' => 'Admin', 'customer' => 'Customer'] as $key => $name) {
            $role = DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', [$key])->first();
            if ($role) {
                DB::table('roles')->where('id', $role->id)->update(['name' => $name, 'system_key' => $key]);
            } else {
                DB::table('roles')->insert(['name' => $name, 'system_key' => $key]);
            }
        }

        foreach (['view_products', 'edit_products', 'view_orders', 'export_orders'] as $permission) {
            DB::table('permissions')->updateOrInsert(['name' => $permission]);
        }

        $customerId = DB::table('roles')->where('system_key', 'customer')->value('id');
        DB::table('role_permission')->where('role_id', $customerId)->delete();

        // Reduce legacy seeded staff roles to explicit defaults; custom roles are not renamed.
        foreach (['editor' => ['view_products', 'edit_products', 'view_orders'], 'viewer' => ['view_products']] as $name => $allowed) {
            $role = DB::table('roles')->whereRaw('LOWER(TRIM(name)) = ?', [$name])->first();
            if ($role) {
                $allowedIds = DB::table('permissions')->whereIn('name', $allowed)->pluck('id');
                DB::table('role_permission')->where('role_id', $role->id)->whereNotIn('permission_id', $allowedIds)->delete();
            }
        }
    }

    public function down(): void
    {
        Schema::table('role_permission', fn (Blueprint $table) => $table->dropUnique(['role_id', 'permission_id']));
        Schema::table('permissions', fn (Blueprint $table) => $table->dropUnique(['name']));
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropUnique(['name']);
            $table->dropUnique(['system_key']);
            $table->dropColumn('system_key');
        });
        // Intentionally do not restore excessive privileges or duplicates.
    }
};
