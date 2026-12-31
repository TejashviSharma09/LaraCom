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
            'shipping_address' => ['required_without:address_id', 'prohibits:address_id', 'string', 'max:500'],
            'address_id' => ['required_without:shipping_address', 'prohibits:shipping_address', 'integer', 'min:1'],
            'email' => ['prohibited'],
            'payment_id' => ['prohibited'],
        ];
    }
}
