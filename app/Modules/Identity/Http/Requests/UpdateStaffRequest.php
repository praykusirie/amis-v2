<?php

namespace App\Modules\Identity\Http\Requests;

use App\Models\User;
use App\Modules\Identity\Support\StaffFieldRules;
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

            if ((string) $this->input('email') !== $target->email && ! $this->user()->can('changeEmail', $target)) {
                abort(403, 'Only an admin may change this email.');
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
            ...StaffFieldRules::rules(),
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
        ];
    }
}
