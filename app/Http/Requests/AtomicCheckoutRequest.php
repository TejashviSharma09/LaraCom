<?php

namespace App\Http\Requests;

use App\Enums\PaymentGateway;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AtomicCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:variant_id,quantity'],
            'items.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,20'],
            'checkout_key' => ['required', 'uuid'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'shipping_address' => ['required_without:address_id', 'prohibits:address_id', 'string', 'max:500'],
            'address_id' => ['required_without:shipping_address', 'prohibits:shipping_address', 'integer', 'min:1'],
            'shipping_method' => ['required', Rule::in(['pickup', 'test_shipping'])],
            'gateway' => ['required', Rule::enum(PaymentGateway::class)],
            'coupon' => ['prohibited'],
            'email' => ['prohibited'],
            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'currency' => ['prohibited'],
            'total' => ['prohibited'],
            'total_minor' => ['prohibited'],
            'amount' => ['prohibited'],
            'payment_id' => ['prohibited'],
        ];
    }
}
