<?php
namespace App\Actions\Inventory;

use App\Enums\PermissionName;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdjustInventory
{
    public function __construct(private ApplyInventoryMovement $ledger) {}
    public function __invoke(User $actor, ProductVariant $variant, string $key, int $delta, string $reason, ?string $note): array
    {
        abort_unless($actor->hasVerifiedEmail() && $actor->hasAccess(PermissionName::AdjustInventory),403);
        if (!in_array($reason,['opening','receipt','correction'],true) || abs($delta)>1000000000
            || ($reason==='opening' && $delta<0) || ($reason==='receipt' && $delta<=0)
            || ($reason==='correction' && ($delta===0 || trim((string)$note)===''))) {
            throw ValidationException::withMessages(['quantity'=>'Invalid adjustment or missing correction note.']);
        }
        return DB::transaction(function () use ($actor,$variant,$key,$delta,$reason,$note) {
            $variant=ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            $inventory=$variant->inventory()->lockForUpdate()->first();
            if (!$inventory) {
                if ($reason!=='opening') { throw ValidationException::withMessages(['reason'=>'Explicit opening count required.']); }
                $inventory=$variant->inventory()->create(['on_hand'=>0,'reserved'=>0]);
            } elseif ($reason==='opening' && !$inventory->movements()->where('operation_key',$key)->exists()) {
                throw ValidationException::withMessages(['reason'=>'Opening movement already established.']);
            }
            $movement=$this->ledger->apply($inventory,$key,$actor->id,$delta,0,$reason,$note);
            return ['movement_id'=>$movement->id,'on_hand'=>$inventory->on_hand,'reserved'=>$inventory->reserved,'available'=>$inventory->available()];
        },3);
    }
}
