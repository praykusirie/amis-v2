<?php

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** No input; the right to restore this class is checked again inside the action. */
class RestoreRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('trash.restore') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
