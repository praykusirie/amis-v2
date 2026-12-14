<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GrantPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('managePermissions', $this->route('staff'));
    }

    /** Pinned and sensitive grants need a reason and a recent password confirmation. */
    public function isSensitive(): bool
    {
        return in_array(
            $this->input('permission'),
            [...config('permissions_catalog.pinned'), ...config('permissions_catalog.sensitive')],
            true,
        );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'permission' => ['required', 'string', 'exists:permissions,name'],
            'reason' => [$this->isSensitive() ? 'required' : 'nullable', 'string', 'min:10', 'max:500'],
            'version' => ['required', 'string'],
        ];
    }
}
