<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CommerceTransfer extends Model {
    protected $fillable=['user_id','operation_key','kind','fingerprint','status','high_water','artifact','expires_at','next_dispatch_at','dispatch_attempts'];
    protected $hidden=['fingerprint','artifact','user_id'];
    protected function casts(): array { return ['expires_at'=>'immutable_datetime','next_dispatch_at'=>'immutable_datetime','dispatch_attempts'=>'integer']; }
    public function rows() { return $this->hasMany(CommerceTransferRow::class,'transfer_id'); }
}
