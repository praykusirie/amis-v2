<?php

namespace App\Modules\Planning\Http\Requests;

use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\SchemeFileChecker;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** One file, for a class, subject and term the user may write. The file is checked here and again in the Action. */
class StoreSchemeImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $class = SchoolClass::find($this->integer('class_id'));
        $subject = Subject::find($this->integer('subject_id'));
        $term = Term::find($this->integer('term_id'));

        return $class !== null && $subject !== null && $term !== null && $this->user()->can('writePair', [SchemeRow::class, $class, $subject, $term]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'file' => ['required', 'file', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value instanceof UploadedFile && ($problem = SchemeFileChecker::problem($value)) !== null) {
                    $fail($problem);
                }
            }],
        ];
    }
}
