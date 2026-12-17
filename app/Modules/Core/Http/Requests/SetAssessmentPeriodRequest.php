<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\LevelTerm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetAssessmentPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('setAssessmentPeriod', $this->route('levelTerm'));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'period' => ['required', Rule::in(LevelTerm::ASSESSMENT_PERIODS)],
        ];
    }
}
