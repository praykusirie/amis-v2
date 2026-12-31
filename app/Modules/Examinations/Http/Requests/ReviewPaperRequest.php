<?php

namespace App\Modules\Examinations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReviewPaperRequest extends FormRequest
{
    /** Gate::authorize, not can(): a reviewer of another section must get 404. */
    public function authorize(): bool
    {
        Gate::authorize('review', $this->route('paper'));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['decision' => ['required', 'in:approved,rejected'], 'comment' => ['nullable', 'string', 'max:2000']];
    }
}
