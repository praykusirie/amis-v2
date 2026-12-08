<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdateStudentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Student $student, array $data, User $actor): Student
    {
        Gate::forUser($actor)->authorize('update', $student);

        return DB::transaction(function () use ($student, $data, $actor): Student {
            $before = $student->toArray();

            $student->update([
                'admission_number' => $data['admission_number'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'preferred_name' => $data['preferred_name'] ?? null,
                'date_of_birth' => $data['date_of_birth'],
                'gender' => $data['gender'],
                'nationality' => $data['nationality'],
                'house' => $data['house'] ?? null,
            ]);

            AuditService::log($actor, 'update', 'student', $student->id, $before, $student->fresh()->toArray());

            return $student->fresh();
        });
    }
}
