<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class PaymentRefund extends Model
{
    protected $fillable=['payment_attempt_id','actor_id','reference','operation_key','amount_minor','currency','status',
        'provider_refund_id','reason','last_reconciled_at'];
    protected function casts(): array { return ['amount_minor'=>'integer','last_reconciled_at'=>'immutable_datetime']; }
    public function attempt() { return $this->belongsTo(PaymentAttempt::class,'payment_attempt_id'); }
}
