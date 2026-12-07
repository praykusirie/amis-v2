<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteClassAction
{
    public function execute(SchoolClass $class, User $actor): void
    {
        $class->loadMissing('yearGroup');

        Gate::forUser($actor)->authorize('delete', $class);

        DB::transaction(function () use ($class, $actor) {
            $locked = SchoolClass::lockForUpdate()->findOrFail($class->id);

            // shortcut: enrollment check not enforced until task 1.4 (enrollments table)
            // TODO(task 1.4): refuse if student_enrollments rows exist for this class

            $before = $locked->toArray();
            $locked->delete();

            AuditService::log($actor, 'delete', 'class', $class->id, $before, null);
        });
    }
}
