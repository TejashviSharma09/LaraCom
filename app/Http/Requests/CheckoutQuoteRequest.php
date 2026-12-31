<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:product_id,variant_id,quantity'],
            'items.*.product_id' => ['required_without:items.*.variant_id', 'prohibits:items.*.variant_id', 'integer', 'min:1', 'distinct'],
            'items.*.variant_id' => ['required_without:items.*.product_id', 'prohibits:items.*.product_id', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'total' => ['prohibited'],
            'amount' => ['prohibited'],
            'currency' => ['prohibited'],
            'status' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }
}
