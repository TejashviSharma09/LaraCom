<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, PermissionSeeder::class]);
        if (app()->environment(['local', 'testing'])) {
            $this->call([RolePermissionSeeder::class, UserSeeder::class, ProductSeeder::class]);
        }
        // Production authorization assignments and administrators require explicit provisioning.
    }
}
