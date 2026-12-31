<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Reservation extends Model
{
    protected $fillable=['order_id','variant_id','quantity','status','expires_at'];
    protected function casts(): array { return ['quantity'=>'integer','expires_at'=>'immutable_datetime']; }
}
