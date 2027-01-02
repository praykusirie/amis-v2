<?php

namespace App\Modules\Examinations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('print', $this->route('paper'));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
