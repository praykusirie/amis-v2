<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\LevelTerm;
use Illuminate\Foundation\Http\FormRequest;

class LevelTermActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $levelTerm = $this->route('levelTerm');

        return match ($this->route()?->getName()) {
            'level-terms.open' => $this->user()->can('reopen', $levelTerm),
            'level-terms.open-edit-window', 'level-terms.close-edit-window' => $this->user()->can('manageWindow', $levelTerm),
            default => $this->user()->can('manageLevel', [LevelTerm::class, $levelTerm?->level]),
        };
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
