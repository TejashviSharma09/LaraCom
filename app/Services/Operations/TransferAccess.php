<?php
namespace App\Services\Operations;
use App\Models\{CommerceTransfer,Order,Product,User};
use Illuminate\Support\Facades\Gate;
final class TransferAccess {
    public function allowed(?User $user,string $kind): bool {
        return $user && $user->hasVerifiedEmail() && match($kind) {
            'import'=>Gate::forUser($user)->allows('create',Product::class),
            'export'=>Gate::forUser($user)->allows('export',Order::class),
            default=>false,
        };
    }
    public function current(CommerceTransfer $transfer): bool {
        return $this->allowed(User::find($transfer->user_id),$transfer->kind);
    }
}
