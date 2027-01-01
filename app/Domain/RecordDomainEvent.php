<?php

namespace App\Domain;

use App\Models\CommerceOutbox;
use App\Models\DomainOutbox;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RecordDomainEvent
{
    public function paid(CommerceOutbox $source): void
    {
        if ($source->event_type !== 'sandbox_order_paid' || ($source->payload['environment'] ?? null) !== 'sandbox') {
            throw new LogicException('Invalid paid event source.');
        }

        $this->record('order_paid', 'order-paid:'.$source->order_id, $source->order_id,
            ['commerce_outbox_id' => $source->id]);
    }

    public function shipped(int $orderId, int $fulfillmentId): void
    {
        $this->record('order_shipped', 'order-shipped:'.$orderId, $orderId, ['fulfillment_id' => $fulfillmentId]);
    }

    public function inventoryLow(int $variantId, int $movementId, int $available, int $threshold): void
    {
        $this->record('inventory_low', 'inventory-low:'.$movementId, $variantId,
            ['movement_id' => $movementId, 'available' => $available, 'threshold' => $threshold]);
    }

    public function registered(int $userId): void
    {
        $this->record('user_registered', 'user-registered:'.$userId, $userId, []);
    }

    private function record(string $type, string $key, int $subjectId, array $payload): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Domain events must be recorded with their source transaction.');
        }

        // The producer already holds the aggregate lock (or just inserted the aggregate).
        // The unique operation key is the durable replay boundary.
        $row = DomainOutbox::query()->firstOrCreate(['event_key' => $key], [
            'event_type' => $type, 'subject_id' => $subjectId, 'payload' => $payload, 'available_at' => now(),
        ]);

        if ($row->event_type !== $type || $row->subject_id !== $subjectId || $row->payload != $payload) {
            throw new LogicException('Conflicting domain event identity.');
        }
    }
}
