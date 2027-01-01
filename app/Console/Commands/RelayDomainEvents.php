<?php

namespace App\Console\Commands;

use App\Domain\RelayDomainEvent;
use App\Models\DomainOutbox;
use App\Payments\SandboxGuard;
use Illuminate\Console\Command;

final class RelayDomainEvents extends Command
{
    protected $signature = 'laracom:relay-domain-events';
    protected $description = 'Relay committed domain events to durable local effects (no external delivery)';

    public function handle(RelayDomainEvent $relay): int
    {
        $ids = DomainOutbox::query()->whereNull('processed_at')->whereNull('failed_at')
            ->where('available_at', '<=', now())
            ->when(!SandboxGuard::enabled(), fn ($query) => $query->whereNotIn('event_type', ['order_paid', 'order_shipped']))
            ->orderBy('id')->limit(100)->pluck('id');

        $failed = 0;
        foreach ($ids as $id) {
            if (!$relay->handle((int) $id)) {
                $failed++;
            }
        }
        $this->info('Selected: '.$ids->count().'; relay failures: '.$failed);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
