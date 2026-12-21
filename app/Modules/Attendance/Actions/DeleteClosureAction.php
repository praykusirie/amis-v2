<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteClosureAction
{
    public function execute(SchoolClosure $closure, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $closure);

        DB::transaction(function () use ($closure, $actor): void {
            $dates = ['start_date' => Carbon::parse($closure->start_date)->toDateString(), 'end_date' => Carbon::parse($closure->end_date)->toDateString()];
            $closure->delete();
            AuditService::log($actor, 'school_closure.deleted', SchoolClosure::class, $closure->id, $dates, null);
        });
    }
}
