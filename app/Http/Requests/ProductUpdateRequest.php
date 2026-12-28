<?php

namespace App\Http\Requests;

class ProductUpdateRequest extends ProductCreateRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('product')) ?? false;
    }

    public function rules(): array
    {
        $rules = array_map(fn ($rules) => ['sometimes', ...$rules], parent::rules());
        // Existing pre-migration image URLs are left unchanged on unrelated edits.
        if ($this->input('image') === $this->route('product')?->image) {
            $rules['image'] = ['sometimes', 'required', 'string', 'max:255'];
        }

        return $rules;
    }
}
