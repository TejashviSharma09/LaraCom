<?php

namespace App\Actions\Roles;

use App\Models\Role;
use Illuminate\Support\Facades\DB;

final class SaveRole
{
    public function __invoke(?Role $role, string $name, array $permissionIds): Role
    {
        return DB::transaction(function () use ($role, $name, $permissionIds): Role {
            $role = $role ? Role::query()->lockForUpdate()->findOrFail($role->id) : new Role();
            abort_if($role->isSystem(), 403);
            $role->fill(['name' => $name])->save();
            $role->permissions()->sync($permissionIds);

            return $role->load('permissions');
        });
    }
}
