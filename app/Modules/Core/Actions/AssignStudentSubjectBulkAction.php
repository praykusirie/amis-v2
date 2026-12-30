<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * One pupil, several optional subjects in one save. Each subject is judged by the same rules as a single enrolment;
 * if any breaks a rule nothing is saved and the message names it. Subjects the pupil already has are skipped and counted.
 */
class AssignStudentSubjectBulkAction
{
    public const MAX_SUBJECTS = 20;

    public function __construct(private readonly AssignStudentSubjectAction $single) {}

    /**
     * @param  list<int>  $subjectIds
     * @return array{created: int, existed: int}
     *
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, Student $student, SchoolClass $class, AcademicYear $academicYear, array $subjectIds): array
    {
        Gate::forUser($actor)->authorize('create', StudentSubject::class);

        $ids = array_values(array_unique(array_map('intval', $subjectIds)));
        if ($ids === [] || count($ids) > self::MAX_SUBJECTS) {
            throw new \InvalidArgumentException('Choose between 1 and '.self::MAX_SUBJECTS.' subjects.');
        }

        $subjects = Subject::whereIn('id', $ids)->get()->keyBy('id');

        $problems = [];
        foreach ($ids as $id) {
            $subject = $subjects[$id];
            try {
                $this->single->validate($actor, $student, $subject, $class, $academicYear);
            } catch (\InvalidArgumentException $e) {
                $problems[] = "{$subject->name}: {$e->getMessage()}";
            }
        }
        if ($problems !== []) {
            throw new \InvalidArgumentException('Nothing was saved. '.implode(' ', array_slice($problems, 0, 5)));
        }

        $has = StudentSubject::where('student_id', $student->id)
            ->where('academic_year_id', $academicYear->id)
            ->whereIn('subject_id', $ids)
            ->pluck('subject_id')
            ->flip();

        return DB::transaction(function () use ($actor, $student, $class, $academicYear, $ids, $has): array {
            $created = 0;
            $existed = 0;

            foreach ($ids as $subjectId) {
                if ($has->has($subjectId)) {
                    $existed++;

                    continue;
                }

                try {
                    // A savepoint keeps a lost unique-key race from spoiling the rest of the save.
                    $row = DB::transaction(fn () => StudentSubject::create([
                        'student_id' => $student->id,
                        'subject_id' => $subjectId,
                        'class_id' => $class->id,
                        'academic_year_id' => $academicYear->id,
                        'assigned_by' => $actor->id,
                        'assigned_at' => now(),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    $existed++;

                    continue;
                }

                AuditService::log($actor, 'student_subject.assigned', StudentSubject::class, $row->id, null, [
                    'student_id' => $student->id,
                    'subject_id' => $subjectId,
                    'class_id' => $class->id,
                    'academic_year_id' => $academicYear->id,
                ]);
                $created++;
            }

            return ['created' => $created, 'existed' => $existed];
        });
    }
}
