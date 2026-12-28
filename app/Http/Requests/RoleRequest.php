<?php

namespace App\Http\Requests;

use App\Enums\PermissionName;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        return $role instanceof Role
            ? $this->user()->can('update', $role)
            : $this->user()->can('create', Role::class);
    }

    public function rules(): array
    {
        $unique = Rule::unique('roles', 'name');
        if ($this->route('role') instanceof Role) {
            $unique->ignore($this->route('role'));
        }

        return [
            'name' => ['required', 'string', 'max:100', $unique, 'not_regex:/^\s*(admin|customer)\s*$/i'],
            'permissions' => ['present', 'array', 'list', 'max:20'],
            'permissions.*' => ['integer', 'distinct', Rule::exists('permissions', 'id')->whereIn('name', PermissionName::values())],
            'system_key' => ['prohibited'],
        ];
    }
}
