<?php

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TermTotalsIndexRequest extends FormRequest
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
            'term_id' => ['nullable', 'integer'],
        ];
    }
}
