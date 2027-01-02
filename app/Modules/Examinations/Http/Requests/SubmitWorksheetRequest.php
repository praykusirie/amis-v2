<?php

namespace App\Modules\Examinations\Http\Requests;

use App\Modules\Examinations\Support\ExamSettings;

/** No window: a worksheet is not reviewed. Which class and subject is decided in the Action (policy). */
class SubmitWorksheetRequest extends SubmitPaperRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
        ] + self::paperRules(ExamSettings::worksheetTypes());
    }
}
