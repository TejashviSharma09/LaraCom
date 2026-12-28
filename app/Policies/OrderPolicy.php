<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function view(User $user, Order $order): Response
    {
        $allowed = $user->hasVerifiedEmail() && (
            $user->hasAccess(PermissionName::ViewOrders)
            || ($order->user_id !== null && (int) $order->user_id === (int) $user->id)
        );

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function export(User $user): bool
    {
        return $user->hasAccess(PermissionName::ViewOrders) && $user->hasAccess(PermissionName::ExportOrders);
    }
}
