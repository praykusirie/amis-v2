<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Support\StaffFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('staff.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...StaffFieldRules::rules(),
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', Rule::in(Role::pluck('name'))],
            'section_ids' => ['nullable', 'array'],
            'section_ids.*' => ['integer', 'exists:sections,id'],
            'staff_number' => ['nullable', 'string', 'max:50', 'unique:staff_profiles,staff_number'],
        ];
    }
}
