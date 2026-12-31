<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    public $timestamps=false;
    protected $fillable=['actor_id','operation_key','fingerprint','on_hand_delta','reserved_delta','reason','note','created_at'];
    protected $hidden=['fingerprint'];
    protected function casts(): array { return ['on_hand_delta'=>'integer','reserved_delta'=>'integer','created_at'=>'immutable_datetime']; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Ledger entries are immutable.'));
        static::deleting(fn () => throw new \LogicException('Ledger entries are immutable.'));
    }
}
