<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PhoneChallenge extends Model {
    public $incrementing=false;protected $keyType='string';
    protected $fillable=['id','user_id','recipient','recipient_hash','code_hash','status','attempts','expires_at','consumed_at'];
    protected $hidden=['recipient','recipient_hash','code_hash'];
    protected function casts(): array { return ['recipient'=>'encrypted','expires_at'=>'immutable_datetime','consumed_at'=>'immutable_datetime','attempts'=>'integer']; }
}
