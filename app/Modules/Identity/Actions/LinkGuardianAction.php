<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LinkGuardianAction
{
    /**
     * @param  array<string, mixed>  $pivotData
     */
    public function execute(Student $student, Guardian $guardian, array $pivotData, User $actor): void
    {
        Gate::forUser($actor)->authorize('linkStudent', [Guardian::class, $student]);

        DB::transaction(function () use ($student, $guardian, $pivotData, $actor): void {
            $student->guardians()->syncWithoutDetaching([
                $guardian->id => [
                    'relation' => $pivotData['relation'] ?? 'Parent/Guardian',
                    'is_primary' => $pivotData['is_primary'] ?? false,
                    'receive_reports' => $pivotData['receive_reports'] ?? true,
                ],
            ]);

            AuditService::log(
                $actor,
                'link',
                'guardian_student',
                "{$guardian->id}:{$student->id}",
                null,
                ['guardian_id' => $guardian->id, 'student_id' => $student->id] + $pivotData,
            );

            // A guardian who can already sign in sees this pupil at once: leave a trail of it.
            if ($guardian->user_id !== null) {
                AuditService::log($actor, 'portal.child_linked', 'guardian', $guardian->id, null, ['student_id' => $student->id, 'user_id' => $guardian->user_id]);
            }
        });
    }
}
