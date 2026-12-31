<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Foundation\Http\FormRequest;

/** Which class and subject is decided in the Action (policy). */
class StoreExcuseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', ExaminationSubmission::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'window_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
