<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Support\DashboardPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which view and which day the dashboard shows. */
class DashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.daily.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::in(DashboardPage::VIEWS)],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
