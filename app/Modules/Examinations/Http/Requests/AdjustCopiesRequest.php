<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Support\ExamSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AdjustCopiesRequest extends FormRequest
{
    /** Gate::authorize, not can(): a coordinator of another section must get 404. */
    public function authorize(): bool
    {
        Gate::authorize('editCopies', $this->route('paper'));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['copies_required' => ['required', 'integer', 'min:1', 'max:'.ExamSettings::maxCopies()]];
    }
}
