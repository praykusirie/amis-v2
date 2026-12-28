<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Who may run this class or section is the policy, checked again in the action and in the job. */
class StartReportCardBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('open', ReportCard::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'scope' => ['sometimes', 'in:class,section'],
        ];
    }
}
