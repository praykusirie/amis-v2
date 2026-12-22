<?php

namespace App\Modules\Attendance\Support;

use DomainException;
use Illuminate\Http\JsonResponse;

/** The term is closed or released and no edit window is open. */
class RegisterLocked extends DomainException
{
    public function render(): JsonResponse
    {
        return response()->json(['code' => 'locked', 'message' => $this->getMessage()], 423);
    }
}
