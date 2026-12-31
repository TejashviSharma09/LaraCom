<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Cart extends Model
{
    protected $fillable=['user_id','guest_hash','merged_at'];
    protected $hidden=['guest_hash','user_id'];
    protected function casts(): array { return ['merged_at'=>'immutable_datetime']; }
    public function items() { return $this->hasMany(CartLine::class); }
}
