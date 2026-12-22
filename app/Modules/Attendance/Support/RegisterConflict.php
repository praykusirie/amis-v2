<?php

namespace App\Modules\Attendance\Support;

use DomainException;
use Illuminate\Http\JsonResponse;

/** Someone saved one of these rows since the page loaded. Nothing was saved; the answer carries the stored rows. */
class RegisterConflict extends DomainException
{
    /** @param  list<array<string, mixed>>  $rows */
    public function __construct(public array $rows)
    {
        parent::__construct('Someone else changed this register. Nothing was saved. The rows now show what is stored; check them and save again.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['code' => 'conflict', 'message' => $this->getMessage(), 'rows' => $this->rows], 409);
    }
}
