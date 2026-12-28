<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdministrator();
    }

    public function view(User $actor, User $subject): bool
    {
        return $actor->isAdministrator() || $actor->is($subject);
    }

    public function create(User $actor): bool
    {
        return $actor->isAdministrator();
    }

    // Admin provisioning and removal are trusted-CLI operations only.
    public function update(User $actor, User $subject): bool
    {
        return $actor->isAdministrator() && ! $subject->isAdministrator() && ! $actor->is($subject);
    }

    public function delete(User $actor, User $subject): bool
    {
        return $this->update($actor, $subject);
    }
}
