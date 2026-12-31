<?php

namespace App\Payments;

final readonly class GatewaySession
{
    public function __construct(public string $providerOrderId, public array $clientData) {}
}
