<?php

namespace App\Enums;

enum PaymentAttemptStatus: string
{
    case Created = 'created';
    case Initializing = 'initializing';
    case Ready = 'ready';
    case Capturing = 'capturing';
    case Uncertain = 'uncertain';
    case Refunded = 'refunded';
    case Succeeded = 'succeeded';
    case Review = 'review';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
