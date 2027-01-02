<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\RoleSetting;
use Illuminate\Foundation\Http\FormRequest;

/** Only these keys are read; a role's name, rank, system flag and creator never come from the request. */
class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', RoleSetting::class);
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
        ];
    }
}
