<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class DeleteClassAction
{
    public function execute(SchoolClass $class, User $actor): void
    {
        $class->loadMissing('yearGroup');

        Gate::forUser($actor)->authorize('delete', $class);

        DB::transaction(function () use ($class, $actor) {
            $locked = SchoolClass::lockForUpdate()->findOrFail($class->id);

            if (Enrollment::where('class_id', $locked->id)->exists()) {
                throw new InvalidArgumentException('Cannot delete a class with existing student enrollments.');
            }

            $before = $locked->toArray();
            $locked->delete();

            AuditService::log($actor, 'delete', 'class', $class->id, $before, null);
        });
    }
}
