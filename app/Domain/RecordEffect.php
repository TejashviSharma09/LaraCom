<?php

namespace App\Domain;

use App\Models\DomainEffect;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RecordEffect
{
    public function create(int $outboxId, string $channel, string $recipient, array $payload, string $status = 'recorded'): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Local effects must be recorded in the relay transaction.');
        }

        DomainEffect::query()->firstOrCreate(
            ['outbox_id' => $outboxId, 'channel' => $channel, 'recipient_key' => $recipient],
            ['payload' => $payload, 'status' => $status]
        );
    }
}
