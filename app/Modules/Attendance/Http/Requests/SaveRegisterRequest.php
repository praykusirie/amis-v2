<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Models\DailyAttendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shape only. Who may record which class, and which day, is the policy's and the action's job. */
class SaveRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.daily.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.student_id' => ['required', 'integer'],
            'rows.*.status' => ['required', Rule::in(DailyAttendance::STATUSES)],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
            'rows.*.version' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
