<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = Permission::all();
        $adminRole = Role::where("name", "Admin")->first();
        foreach( $permissions as $permission ) {
            DB::table("role_permission")->insert([
                "role_id" => $adminRole->id,
                "permission_id" => $permission->id,
            ]);
        }

        $editorRole = Role::where("name", "Editor")->first();
        foreach( $permissions as $permission ) {
            if( !in_array( $permission->name, ["edit_roles"], true ) ) {
                DB::table("role_permission")->insert([
                    "role_id" => $editorRole->id,
                    "permission_id" => $permission->id,
                ]);
            }
        }

        $viewerRole = Role::where("name", "Viewer")->first();
        $viewerPermissions = ["view_users", "view_roles", "view_products", "view_orders"];
        foreach( $permissions as $permission ) {
            if( in_array( $permission->name, $viewerPermissions, true ) ) {
                DB::table("role_permission")->insert([
                    "role_id" => $viewerRole->id,
                    "permission_id" => $permission->id,
                ]);
            }
        }
    }
}
