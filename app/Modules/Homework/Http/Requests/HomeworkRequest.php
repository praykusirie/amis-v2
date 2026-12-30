<?php

namespace App\Modules\Homework\Http\Requests;

use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\AttachmentChecker;
use App\Modules\Homework\Support\HomeworkLimits;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Create and edit share these rules. Who may post is decided in the Action (policy), not here. Files are checked here AND again in the Action. */
class HomeworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $editing = $this->isMethod('PUT');

        return [
            'class_id' => [$editing ? 'prohibited' : 'required', 'integer', 'exists:classes,id'],
            'subject_id' => [$editing ? 'prohibited' : 'required', 'integer', 'exists:subjects,id'],
            'kind' => ['required', Rule::in(HomeworkPost::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['nullable', 'string', 'max:4000'],
            'due_date' => [Rule::requiredIf(fn () => $this->input('kind') === 'homework'), 'nullable', 'date_format:Y-m-d'],
            'version' => [$editing ? 'required' : 'prohibited', 'integer'],
            'files' => ['nullable', 'array', 'max:'.HomeworkLimits::MAX_FILES],
            'files.*' => [function (string $attribute, mixed $value, Closure $fail): void {
                if (! $value instanceof UploadedFile) {
                    $fail('Choose a file to upload.');

                    return;
                }
                if (($problem = AttachmentChecker::problem($value)) !== null) {
                    $fail($problem);
                }
            }],
            'detach' => ['nullable', 'array', 'max:'.HomeworkLimits::MAX_FILES],
            'detach.*' => ['string', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'due_date.required' => 'Homework needs a due date. A worksheet does not.',
            'files.max' => 'A post can have at most '.HomeworkLimits::MAX_FILES.' files.',
        ];
    }

    /** @return list<UploadedFile> */
    public function uploads(): array
    {
        return array_values(array_filter((array) $this->file('files'), fn ($f) => $f instanceof UploadedFile));
    }
}
