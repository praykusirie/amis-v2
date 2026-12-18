<?php

namespace App\Modules\Assessment\Services;

use DomainException;
use Illuminate\Http\JsonResponse;

/** Entry is closed. Not a validation error: the typed mark is fine, the term or period is not open. */
class EntryLockedException extends DomainException
{
    /** 423 with a code the grid reads, so it keeps the typed marks on screen. */
    public function render(): JsonResponse
    {
        return response()->json(['code' => 'locked', 'message' => $this->getMessage()], 423);
    }
}
