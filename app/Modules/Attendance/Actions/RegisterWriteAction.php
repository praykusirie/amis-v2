<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\RegisterLocked;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Attendance\Support\TermGate;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** What saving and clearing a register share. Everything here runs inside the caller's transaction, so access and dates are read at the moment of writing. */
abstract class RegisterWriteAction
{
    /**
     * The person must still be active and still hold the right; the date must be a school day inside a term that is not locked.
     *
     * @param  SchoolClass  $class  with yearGroup.section loaded
     * @param  string  $ability  record or clear (policy methods)
     */
    protected function prepare(User $actor, SchoolClass $class, string $date, string $ability): Term
    {
        if (! User::whereKey($actor->id)->sharedLock()->value('is_active')) {
            throw new AuthorizationException;
        }
        // A fresh instance, so roles and class staff are read now and not from what the request began with.
        Gate::forUser(User::findOrFail($actor->id))->authorize($ability, [DailyAttendance::class, $class]);

        if ($date > SchoolCalendar::today()) {
            $this->refuse('date', 'Attendance cannot be recorded for a day that has not happened yet.');
        }
        $term = SchoolCalendar::term($date) ?? $this->refuse('date', 'No open term for this date.');
        $off = SchoolCalendar::offReason($date);
        if ($off !== null) {
            $this->refuse('date', $off === 'weekend' ? 'That day is a weekend. There is no register.' : 'The school is closed that day. There is no register.');
        }
        $locked = TermGate::lockedMessage($term, $class);
        if ($locked !== null) {
            throw new RegisterLocked($locked);
        }

        return $term;
    }

    protected function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
