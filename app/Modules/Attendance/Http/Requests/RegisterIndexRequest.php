<?php

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Which class and day to open. */
class RegisterIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.daily.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
