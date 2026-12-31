<?php

namespace App\Modules\Examinations\Http\Requests;

use Illuminate\Support\Facades\Gate;

/** The window, class and subject come from the rejected paper, so they are not accepted here. */
class ResubmitPaperRequest extends SubmitPaperRequest
{
    public function authorize(): bool
    {
        Gate::authorize('resubmit', $this->route('paper'));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::paperRules();
    }
}
