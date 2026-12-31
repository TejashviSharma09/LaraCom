<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentEvent extends Model
{
    protected $fillable=['gateway','provider_account','event_id','event_type','provider_order_id','payload_hash','status','attempts','next_attempt_at'];
    protected function casts(): array { return ['next_attempt_at'=>'immutable_datetime']; }
}
