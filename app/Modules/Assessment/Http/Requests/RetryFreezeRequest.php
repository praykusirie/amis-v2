<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RetryFreezeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('retry', $this->route('release')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
