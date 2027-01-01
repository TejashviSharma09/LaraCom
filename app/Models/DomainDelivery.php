<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DomainDelivery extends Model {
    protected $fillable=['effect_id','transport','status','provider_sid'];
    protected $hidden=['provider_sid'];
}
