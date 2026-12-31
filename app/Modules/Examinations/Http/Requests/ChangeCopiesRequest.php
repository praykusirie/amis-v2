<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Support\ExamSettings;
use Illuminate\Foundation\Http\FormRequest;

class ChangeCopiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('changeCopies', $this->route('paper')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['copies_required' => ['required', 'integer', 'min:1', 'max:'.ExamSettings::maxCopies()]];
    }
}
