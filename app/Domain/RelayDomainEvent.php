<?php

namespace App\Domain;

use App\Domain\Events\{InventoryLow, OrderPaid, OrderShipped, UserRegistered};
use App\Models\DomainOutbox;
use App\Payments\SandboxGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

final class RelayDomainEvent
{
    public const MAX_ATTEMPTS = 5;

    public function handle(int $id): bool
    {
        try {
            DB::transaction(function () use ($id): void {
                $row = DomainOutbox::query()->lockForUpdate()->findOrFail($id);
                if ($row->processed_at || $row->failed_at || $row->available_at->isFuture()) {
                    return;
                }
                if (in_array($row->event_type, ['order_paid', 'order_shipped'], true) && !SandboxGuard::enabled()) {
                    return;
                }

                // Dispatch only local DB listeners under this relay transaction. They never send
                // mail, call a provider or mutate checkout state. If any fails, all effects roll back.
                $event = match ($row->event_type) {
                    'order_paid' => new OrderPaid($row->id, $row->subject_id, $row->payload['commerce_outbox_id']),
                    'order_shipped' => new OrderShipped($row->id, $row->subject_id, $row->payload['fulfillment_id']),
                    'inventory_low' => new InventoryLow($row->id, $row->subject_id, $row->payload['movement_id'],
                        $row->payload['available'], $row->payload['threshold']),
                    'user_registered' => new UserRegistered($row->id, $row->subject_id),
                    default => throw new LogicException('Unknown domain event type.'),
                };
                Event::dispatch($event);
                $row->update(['processed_at' => now()]);
            }, 3);
            return true;
        } catch (Throwable $exception) {
            // Record retry state outside the failed effects transaction; another relay may
            // have completed the work in the meantime. Never log payloads or raw exceptions.
            DB::transaction(function () use ($id): void {
                $row = DomainOutbox::query()->lockForUpdate()->findOrFail($id);
                if ($row->processed_at || $row->failed_at || $row->available_at->isFuture()) {
                    return;
                }
                $attempts = $row->attempts + 1;
                $row->update(['attempts' => $attempts, 'available_at' => now()->addSeconds(30 * 2 ** ($attempts - 1)),
                    'failed_at' => $attempts >= self::MAX_ATTEMPTS ? now() : null]);
            }, 3);
            Log::warning('Domain event relay failed', ['outbox_id' => $id, 'type' => $exception::class]);
            return false;
        }
    }
}
