<?php

namespace App\Modules\Examinations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class DecideExcuseRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('decide', $this->route('excuse'));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:2000']];
    }
}
