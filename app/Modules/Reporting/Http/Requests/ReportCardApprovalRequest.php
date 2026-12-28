<?php

namespace App\Modules\Reporting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Approve, publish, unpublish or withdraw for one class (optionally some pupils) or a whole section. Access is decided by the policy in the action. */
class ReportCardApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needsReason = in_array($this->route()?->getActionMethod(), ['unpublish', 'withdraw'], true);

        return [
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'scope' => ['nullable', 'in:class,section'],
            'student_ids' => ['nullable', 'array', 'max:500'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'min:10', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.min' => 'Write a reason of at least 10 characters.', 'reason.required' => 'Write a reason of at least 10 characters.'];
    }
}
