<?php
namespace App\Actions\Inventory;

use App\Domain\RecordDomainEvent;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use Illuminate\Validation\ValidationException;

final class ApplyInventoryMovement
{
    // Caller must hold variant + inventory row locks in that order, inside a transaction.
    public function apply(Inventory $inventory, string $key, ?int $actor, int $onHand, int $reserved, string $reason, ?string $note): InventoryMovement
    {
        $hash=hash('sha256',json_encode([$inventory->variant_id,$actor,$onHand,$reserved,$reason,$note],JSON_THROW_ON_ERROR));
        $previous=InventoryMovement::query()->where('operation_key',$key)->first();
        if ($previous) {
            if (!hash_equals($previous->fingerprint,$hash)) {
                throw ValidationException::withMessages(['operation_key'=>'Operation key already used for another movement.']);
            }
            return $previous;
        }
        $previousAvailable = $inventory->available();
        $nextHand=$inventory->on_hand+$onHand;
        $nextReserved=$inventory->reserved+$reserved;
        if ($nextHand<0 || $nextHand>1000000000 || $nextReserved<0 || $nextReserved>$nextHand) {
            throw ValidationException::withMessages(['quantity'=>'Stock or reservation bounds exceeded.']);
        }
        $movement=$inventory->movements()->create(['operation_key'=>$key,'fingerprint'=>$hash,'actor_id'=>$actor,
            'on_hand_delta'=>$onHand,'reserved_delta'=>$reserved,'reason'=>$reason,'note'=>$note,'created_at'=>now()]);
        $inventory->update(['on_hand'=>$nextHand,'reserved'=>$nextReserved]);
        $threshold = (int) app(\App\Contracts\StoreSettings::class)->get('catalog.low_stock_threshold');
        if ($previousAvailable > $threshold && $inventory->available() <= $threshold) {
            app(RecordDomainEvent::class)->inventoryLow($inventory->variant_id, $movement->id, $inventory->available(), $threshold);
        }
        return $movement;
    }
}
