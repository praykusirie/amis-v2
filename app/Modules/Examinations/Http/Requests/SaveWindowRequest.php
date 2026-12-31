<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** A new window's section scope (404) is decided by the policy in the Action. */
class SaveWindowRequest extends FormRequest
{
    public function authorize(): bool
    {
        // On an edit, scope is judged before validation, so another section's window is a 404 whatever is posted.
        if (($window = $this->route('window')) !== null) {
            Gate::authorize('update', $window);
        }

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
