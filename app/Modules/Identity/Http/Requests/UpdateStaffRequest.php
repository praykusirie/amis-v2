<?php

namespace App\Modules\Identity\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $target */
        $target = $this->route('staff');

        return $this->user()->can('update', $target);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function () {
            /** @var User $target */
            $target = $this->route('staff');

            if ((string) $this->input('email') !== $target->email && ! $this->user()->can('staff.manage')) {
                abort(403, 'Changing email requires staff.manage permission.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('staff');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($target->id),
            ],
            'staff_number' => [
                'nullable', 'string', 'max:50',
                Rule::unique('staff_profiles', 'staff_number')->ignore(
                    $target->staffProfile?->id
                ),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract'])],
            'date_joined' => ['nullable', 'date'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
