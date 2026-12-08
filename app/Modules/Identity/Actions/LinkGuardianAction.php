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
        Gate::forUser($actor)->authorize('update', $student);
        Gate::forUser($actor)->authorize('create', Guardian::class);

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
        });
    }
}
