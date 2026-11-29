<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $id = $this->route("id");
        return [
            "first_name" => "sometimes|required|string|max:255",
            "last_name" => "sometimes|required|string|max:255",
            // "email" => "sometimes|required|email|unique:users,email,$id",
            "email" => [
                "sometimes",
                "required",
                "email",
                Rule::unique("users", "email")->ignore($id),
            ],
            "role_id" => "sometimes|required"
        ];
    }
}
