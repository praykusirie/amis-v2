<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeactivateSubjectAction
{
    /**
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(Subject $subject, User $actor): Subject
    {
        Gate::forUser($actor)->authorize('delete', $subject);

        if (! $subject->is_active) {
            throw new \InvalidArgumentException('Subject is already inactive.');
        }

        return DB::transaction(function () use ($subject, $actor): Subject {
            $subject->lockForUpdate()->find($subject->id);

            $subject->update(['is_active' => false]);

            AuditService::log($actor, 'subject.deactivated', Subject::class, $subject->id, ['is_active' => true], ['is_active' => false]);

            return $subject;
        });
    }
}
