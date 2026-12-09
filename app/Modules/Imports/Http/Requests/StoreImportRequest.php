<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Http\FormRequest;

class StoreImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Import::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:5120',
                'mimes:csv,xlsx',
                'mimetypes:text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
            'default_class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'update_contacts_only' => ['nullable', 'boolean'],
        ];
    }
}
