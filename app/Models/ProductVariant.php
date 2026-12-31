<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProductVariant extends Model
{
    protected $fillable = ['sku', 'fingerprint', 'price_minor', 'currency', 'active'];
    protected function casts(): array { return ['price_minor' => 'integer', 'active' => 'boolean']; }
    public function inventory() { return $this->hasOne(Inventory::class,'variant_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function options(): BelongsToMany
    {
        return $this->belongsToMany(AttributeOption::class, 'variant_options', 'variant_id', 'option_id')->withPivot('attribute_id');
    }
}
