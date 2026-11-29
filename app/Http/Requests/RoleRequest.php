<?php

namespace App\Http\Requests;

use App\Support\AccessControl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('guard_name', 'web')->ignore($this->route('role'))],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys(AccessControl::ASSIGNABLE))],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama peran', 'permissions.*' => 'hak akses'];
    }
}
