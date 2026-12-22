<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Support\TermGate;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** What syncing and editing term totals share. Runs inside the caller's transaction, so access and the term lock are read at the moment of writing. */
abstract class TermTotalsWriteAction
{
    /**
     * The person must still be active and still hold the right, and the term must not be closed or released without an edit window.
     *
     * @param  SchoolClass  $class  with yearGroup.section loaded
     * @param  string  $ability  sync or edit (policy methods)
     */
    protected function prepare(User $actor, SchoolClass $class, Term $term, string $ability): void
    {
        if (! User::whereKey($actor->id)->sharedLock()->value('is_active')) {
            throw new AuthorizationException;
        }
        // A fresh instance, so roles and class staff are read now and not from what the request began with.
        Gate::forUser(User::findOrFail($actor->id))->authorize($ability, [ReportAttendance::class, $class]);

        $locked = TermGate::lockedMessage($term, $class);
        if ($locked !== null) {
            throw ValidationException::withMessages(['term' => $locked]);
        }
    }
}
