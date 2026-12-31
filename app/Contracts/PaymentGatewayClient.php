<?php

namespace App\Contracts;

use App\Models\PaymentAttempt;
use App\Payments\GatewaySession;

interface PaymentGatewayClient
{
    public function account(): string;
    public function refund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation;
    public function inspectRefund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation;
    public function inspect(PaymentAttempt $attempt): \App\Payments\PaymentObservation;
    public function verifyWebhook(\Illuminate\Http\Request $request): ?\App\Payments\WebhookNotice;
    public function initialize(PaymentAttempt $attempt): GatewaySession;
}
