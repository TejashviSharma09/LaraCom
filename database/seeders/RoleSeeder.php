<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // System roles are provisioned by the migration, not inferred from user input.
        Role::firstOrCreate(['name' => 'Editor']);
        Role::firstOrCreate(['name' => 'Viewer']);
    }
}
