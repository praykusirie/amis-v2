<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Only these keys are read; the stored name, rank and system flag never come from the request. */
class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('roles.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'min:3', 'max:40'],
            'description' => ['nullable', 'string', 'max:200'],
            'level' => ['required', 'string', 'in:staff,leader'],
            'managers_may_assign' => ['sometimes', 'boolean'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', 'exists:permissions,name'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'version' => ['required', 'string'],
        ];
    }
}
