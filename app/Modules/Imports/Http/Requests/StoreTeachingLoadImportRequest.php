<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Http\FormRequest;

class StoreTeachingLoadImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [Import::class, 'teaching_load']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:5120',
                'mimetypes:text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        ];
    }
}
