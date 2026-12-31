<?php

namespace App\Enums;

enum PaymentGateway: string
{
    case Stripe = 'stripe';
    case PayPal = 'paypal';
    case Razorpay = 'razorpay';
}
