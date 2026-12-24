<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Whether this user may prepare a card for this pupil (the whole class in scope) is the policy, checked again in the action. */
class GenerateReportCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('open', ReportCard::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
        ];
    }
}
