<?php

namespace App\Payments;

use App\Contracts\PaymentGatewayClient;
use App\Enums\PaymentGateway;
use App\Payments\Gateways\{PaypalGateway,RazorpayGateway,StripeGateway};

class GatewayManager
{
    public function driver(PaymentGateway $gateway): PaymentGatewayClient
    {
        return match ($gateway) {
            PaymentGateway::Stripe => app(StripeGateway::class),
            PaymentGateway::PayPal => app(PaypalGateway::class),
            PaymentGateway::Razorpay => app(RazorpayGateway::class),
        };
    }
}
