<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Rules\ProductImageReference;
use Illuminate\Foundation\Http\FormRequest;

class ProductCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'category_ids' => ['sometimes', 'array', 'list', 'max:20'],
            'category_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'image' => ['required', 'string', 'max:255', new ProductImageReference],
            'price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'],
        ];
    }
}
