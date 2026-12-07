<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\LevelTerm;
use Illuminate\Foundation\Http\FormRequest;

class LevelTermActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageLevel', [
            LevelTerm::class,
            $this->route('levelTerm')?->level,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // minutes is only required for open-edit-window; other actions carry no body
        return [
            'minutes' => ['sometimes', 'integer', 'min:1', 'max:4320'],
        ];
    }
}
