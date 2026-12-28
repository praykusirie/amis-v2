<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Foundation\Http\FormRequest;

class SetReportCardTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('openTerm', ReportCard::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'mode' => ['required', 'in:open,closed'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.min' => 'Write a reason of at least 10 characters.'];
    }
}
