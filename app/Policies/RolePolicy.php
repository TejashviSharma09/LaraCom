<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function view(User $user, Role $role): bool
    {
        return $user->isAdministrator();
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, Role $role): bool
    {
        return $user->isAdministrator() && ! $role->isSystem();
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->update($user, $role);
    }
}
