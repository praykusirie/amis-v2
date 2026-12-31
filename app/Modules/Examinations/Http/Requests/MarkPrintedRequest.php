<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamSettings;
use Illuminate\Foundation\Http\FormRequest;

/** Each paper's section is judged in the Action. */
class MarkPrintedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewPrintQueue', ExaminationSubmission::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.uuid' => ['required', 'uuid', 'distinct', 'exists:examination_submissions,uuid'],
            'items.*.copies_printed' => ['required', 'integer', 'min:1', 'max:'.ExamSettings::maxCopies()],
        ];
    }
}
