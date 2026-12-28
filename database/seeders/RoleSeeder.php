<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::firstOrCreate(["name" => "Admin"]);
        Role::firstOrCreate(["name" => "Editor"]);
        Role::firstOrCreate(["name" => "Viewer"]);
        Role::firstOrCreate(["name" => "Customer"]);
    }
}
