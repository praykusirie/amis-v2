<?php

namespace App\Modules\Examinations\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** For Phase 11 notifications. Nothing listens yet and nothing is sent. */
class ExamSubmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $submissionId) {}
}
