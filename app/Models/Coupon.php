<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Coupon extends Model
{
    protected $fillable=['code','kind','value','currency','minimum_minor','usage_limit','starts_at','ends_at','active'];
    protected function casts():array {return ['value'=>'integer','minimum_minor'=>'integer','usage_limit'=>'integer','redeemed_count'=>'integer','starts_at'=>'immutable_datetime','ends_at'=>'immutable_datetime','active'=>'boolean'];}
}
