<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Homework\Support\AttachmentChecker;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Which class and subject is decided in the Action (policy). The file is checked here AND again in the Action. */
class SubmitPaperRequest extends FormRequest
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
        ] + self::paperRules();
    }

    /**
     * @param  list<string>|null  $types  accepted extensions; exam types when not given
     * @return array<string, mixed> what every submission of a paper carries
     */
    protected static function paperRules(?array $types = null): array
    {
        $types ??= ExamSettings::examTypes();

        return [
            'title' => ['required', 'string', 'max:255'],
            'copies_required' => ['required', 'integer', 'min:1', 'max:'.ExamSettings::maxCopies()],
            'printing_instructions' => ['nullable', 'string', 'max:2000'],
            'needed_by' => ['required', 'date_format:Y-m-d'],
            'file' => ['bail', 'required', function (string $attribute, mixed $value, Closure $fail) use ($types): void {
                if (! $value instanceof UploadedFile) {
                    $fail('Choose a file to upload.');
                } elseif (($problem = AttachmentChecker::problem($value, ExamSettings::maxBytes(), $types)) !== null) {
                    $fail($problem);
                }
            }],
        ];
    }
}
