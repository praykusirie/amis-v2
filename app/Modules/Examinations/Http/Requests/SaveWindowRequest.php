<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The section scope (404) is decided by the policy, in the controller and again in the Action. */
class SaveWindowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', ExaminationWindow::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $editing = $this->isMethod('PUT');

        return [
            'section_id' => [$editing ? 'exclude' : 'required', 'integer', 'exists:sections,id'],
            'title' => ['required', 'string', 'max:200'],
            'opens_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'closes_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:opens_at'],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
        ];
    }

    public function messages(): array
    {
        return ['closes_at.after' => 'The window must close after it opens.'];
    }
}
