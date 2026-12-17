<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\RatingScale;
use Illuminate\Foundation\Http\FormRequest;

class StoreRatingScaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', RatingScale::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'name' => ['required', 'string', 'max:50'],
            'options' => ['required', 'array', 'min:2', 'max:10'],
            'options.*.label' => ['required', 'string', 'max:50'],
            'options.*.description' => ['nullable', 'string', 'max:255'],
            'options.*.legend' => ['nullable', 'string', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'options.*.label' => 'rating name',
            'options.*.description' => 'description',
            'options.*.legend' => 'legend',
        ];
    }
}
