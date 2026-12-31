<?php
namespace App\Payments;

final readonly class PaymentObservation
{
    public function __construct(public string $state,public ?string $paymentId=null) {}
}
