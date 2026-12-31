<?php

namespace App\Enums;

enum OrderStatus: string
{
    case LegacyUnverified = 'legacy_unverified';
    case PendingPayment = 'pending_payment';
    case Expired = 'expired';
    case PaymentReview = 'payment_review';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
    case Paid = 'paid'; // Reserved for the Phase 3 verified-payment transition.
}
