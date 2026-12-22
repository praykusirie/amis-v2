<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class StoreClosureAction
{
    /** @param  array<string, mixed>  $data  start_date, end_date, reason */
    public function execute(array $data, User $actor): SchoolClosure
    {
        Gate::forUser($actor)->authorize('create', SchoolClosure::class);

        $closure = SchoolClosure::create([
            'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'reason' => $data['reason'], 'created_by' => $actor->id,
        ]);
        AuditService::log($actor, 'school_closure.created', SchoolClosure::class, $closure->id, null,
            ['start_date' => (string) $data['start_date'], 'end_date' => (string) $data['end_date']]);

        return $closure;
    }
}
