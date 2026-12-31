<?php

namespace App\Models;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    protected $fillable = ['reference', 'gateway', 'environment', 'status', 'amount_minor', 'currency', 'pricing_snapshot',
        'provider_account', 'provider_order_id', 'provider_payment_id', 'client_session', 'operation_started_at', 'last_reconciled_at'];

    protected $hidden = ['client_session'];

    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => PaymentAttemptStatus::class,
            'amount_minor' => 'integer',
            'pricing_snapshot' => 'array',
            'client_session' => 'encrypted:array',
            'operation_started_at' => 'immutable_datetime',
            'last_reconciled_at' => 'immutable_datetime',
        ];
    }

    public function refunds() { return $this->hasMany(PaymentRefund::class); }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
