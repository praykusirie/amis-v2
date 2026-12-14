<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/** Assign (role in the body) or remove (role in the URL) a role on a staff member. */
class RoleAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeRole', [$this->route('staff'), $this->roleName()]);
    }

    public function roleName(): string
    {
        return (string) ($this->route('role') ?? $this->input('role'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => [$this->route('role') ? 'sometimes' : 'required', 'string', Rule::in(Role::pluck('name'))],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'version' => ['required', 'string'],
        ];
    }
}
