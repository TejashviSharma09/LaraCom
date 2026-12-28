<?php

namespace App\Http\Requests;

use App\Models\Order;

class StoreOrderRequest extends CheckoutQuoteRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    public function rules(): array
    {
        return parent::rules() + [
            'checkout_key' => ['required', 'uuid'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'email' => ['prohibited'],
            'payment_id' => ['prohibited'],
        ];
    }
}
