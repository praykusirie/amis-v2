<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Http\FormRequest;

class StoreStaffImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [Import::class, 'staff']);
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
            'send_now' => ['nullable', 'boolean'],
            'update_roles' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
