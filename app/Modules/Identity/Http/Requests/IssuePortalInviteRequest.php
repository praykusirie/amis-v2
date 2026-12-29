<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssuePortalInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The action checks the policy.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['channel' => ['required', Rule::in(PortalInvite::CHANNELS)]];
    }
}
