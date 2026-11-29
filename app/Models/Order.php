<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<\Database\Factories\OrderFactory> */
    use HasFactory;

    protected $fillable = ["first_name", "last_name", "email"]; 

    public function orderItems(): HasMany {
        return $this->hasMany(OrderItem::class);
    }

    public function getTotalAttribute() {
        return $this->orderItems->sum(function(orderItem $item) {
            return $item->price * $item->quantity;
        });
    }

    public function getNameAttribute() {
        return $this->first_name . " " . $this->last_name;
    }
}
