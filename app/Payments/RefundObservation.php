<?php
namespace App\Payments;

final readonly class RefundObservation
{
    public function __construct(public string $providerId,public string $state) {}
}
