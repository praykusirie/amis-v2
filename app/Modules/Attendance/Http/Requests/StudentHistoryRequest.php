<?php

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Which page of a student's history. The last page is the history cap divided by the page size. */
class StudentHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.daily.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1', 'max:'.(int) ceil(config('attendance.history_cap') / config('attendance.history_page_size'))]];
    }
}
