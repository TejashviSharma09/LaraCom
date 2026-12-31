<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    protected $fillable=['on_hand','reserved'];
    protected function casts(): array { return ['on_hand'=>'integer','reserved'=>'integer']; }
    public function variant() { return $this->belongsTo(ProductVariant::class,'variant_id'); }
    public function movements() { return $this->hasMany(InventoryMovement::class); }
    public function available(): int { return $this->on_hand-$this->reserved; }
}
