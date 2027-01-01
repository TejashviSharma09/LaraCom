<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VerifiedPhone extends Model {
    protected $fillable=['user_id','recipient','verified_at','whatsapp_opted_in_at'];
    protected $hidden=['recipient'];
    protected function casts(): array { return ['recipient'=>'encrypted','verified_at'=>'immutable_datetime','whatsapp_opted_in_at'=>'immutable_datetime']; }
}
