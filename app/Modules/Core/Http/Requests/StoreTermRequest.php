<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\Term;
use Illuminate\Foundation\Http\FormRequest;

class StoreTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Term::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:20'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:127'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ];
    }
}
