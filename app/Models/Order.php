<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Services\MinorMoney;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['first_name', 'last_name', 'email', 'shipping_address', 'user_id', 'status', 'currency',
        'total_minor', 'checkout_key', 'checkout_fingerprint'];
    protected $hidden = ['checkout_fingerprint', 'checkout_key'];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'total_minor' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function getTotalAttribute(): string
    {
        if ($this->total_minor !== null) {
            return MinorMoney::toDecimal($this->total_minor);
        }

        // Legacy display only: never used to reconcile a payment or calculate revenue.
        return number_format($this->orderItems->sum(fn (OrderItem $item) => (float) $item->price * $item->quantity), 2, '.', '');
    }

    public function getNameAttribute(): string
    {
        return $this->first_name.' '.$this->last_name;
    }
}
