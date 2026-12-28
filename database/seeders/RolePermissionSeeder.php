<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Editor' => ['view_products', 'edit_products', 'view_orders'], 'Viewer' => ['view_products']] as $role => $names) {
            Role::where('name', $role)->firstOrFail()->permissions()
                ->sync(Permission::whereIn('name', $names)->pluck('id')->all());
        }
    }
}
