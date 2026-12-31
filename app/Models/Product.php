<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory;

    protected $fillable = ["title", "description", "image", "price", "brand_id"];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'status' => ProductStatus::class, 'published_at' => 'immutable_datetime'];
    }

    public function variants() { return $this->hasMany(ProductVariant::class); }
    public function media() { return $this->hasMany(ProductMedia::class)->orderBy('position')->orderBy('id'); }
    public function translations() { return $this->hasMany(ProductTranslation::class); }

    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function categories(): BelongsToMany { return $this->belongsToMany(Category::class); }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('status', ProductStatus::Published->value)->orWhereNull('status'));
    }

    public function isVisible(): bool
    {
        return $this->status === null || $this->status === ProductStatus::Published;
    }
}
