<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CartLine extends Model
{
    protected $table='cart_items';
    protected $fillable=['variant_id','quantity'];
    protected function casts(): array { return ['quantity'=>'integer']; }
    public function variant() { return $this->belongsTo(ProductVariant::class,'variant_id'); }
}
