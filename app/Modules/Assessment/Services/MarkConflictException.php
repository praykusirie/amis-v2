<?php

namespace App\Modules\Assessment\Services;

use DomainException;
use Illuminate\Http\JsonResponse;

/** Someone saved a cell since this page loaded it. Carries the current cells so the grid can show them. */
class MarkConflictException extends DomainException
{
    /** @param  list<array<string, mixed>>  $cells */
    public function __construct(public readonly array $cells)
    {
        parent::__construct('Some marks were changed by someone else. Nothing was cleared.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['code' => 'conflict', 'message' => $this->getMessage(), 'cells' => $this->cells], 409);
    }
}
