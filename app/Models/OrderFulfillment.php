<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class OrderFulfillment extends Model
{
    protected $fillable=['order_id','status','actor_id','fulfilled_at'];
    protected function casts(): array { return ['fulfilled_at'=>'immutable_datetime']; }
}
