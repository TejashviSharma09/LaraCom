<?php
namespace App\Payments;

final readonly class WebhookNotice
{
    public function __construct(public string $eventId, public string $type, public string $orderId) {}
}
