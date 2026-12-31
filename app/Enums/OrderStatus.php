<?php

namespace App\Enums;

enum OrderStatus: string
{
    case LegacyUnverified = 'legacy_unverified';
    case PendingPayment = 'pending_payment';
    case Expired = 'expired';
    case Paid = 'paid'; // Reserved for the Phase 3 verified-payment transition.
}
