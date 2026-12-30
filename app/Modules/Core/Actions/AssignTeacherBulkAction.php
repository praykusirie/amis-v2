<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * One teacher, many class and subject pairs in one save (a teacher of Maths in 7A and 7B and ICT in 9A and 9B, or of
 * both primary and secondary). Every pair is judged by the same rules as a single assignment; if any pair breaks a
 * rule nothing is saved and the message names those pairs. Pairs that already exist are skipped and counted.
 */
class AssignTeacherBulkAction
{
    public const MAX_PAIRS = 200;

    public function __construct(private readonly AssignTeacherAction $single) {}

    /**
     * @param  list<array{class_id: int, subject_id: int}>  $pairs
     * @return array{created: int, existed: int}
     *
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, User $teacher, AcademicYear $academicYear, array $pairs): array
    {
        Gate::forUser($actor)->authorize('create', TeacherAssignment::class);

        $unique = [];
        foreach ($pairs as $pair) {
            $unique[$pair['class_id'].':'.$pair['subject_id']] = ['class_id' => (int) $pair['class_id'], 'subject_id' => (int) $pair['subject_id']];
        }
        if (count($unique) === 0 || count($unique) > self::MAX_PAIRS) {
            throw new \InvalidArgumentException('Choose between 1 and '.self::MAX_PAIRS.' class and subject combinations.');
        }

        $this->single->validateTeacher($teacher);

        $classes = SchoolClass::with('yearGroup')->whereIn('id', array_column($unique, 'class_id'))->get()->keyBy('id');
        $subjects = Subject::whereIn('id', array_column($unique, 'subject_id'))->get()->keyBy('id');
        $actorSectionIds = $actor->scopedSections()->pluck('sections.id');

        $problems = [];
        foreach ($unique as $pair) {
            $class = $classes[$pair['class_id']];
            $subject = $subjects[$pair['subject_id']];
            try {
                $this->single->validatePair($actor, $class, $subject, $actorSectionIds);
            } catch (\InvalidArgumentException $e) {
                $problems[] = "{$subject->name} in {$class->display_name}: {$e->getMessage()}";
            }
        }
        if ($problems !== []) {
            $shown = array_slice($problems, 0, 5);
            $more = count($problems) - count($shown);

            throw new \InvalidArgumentException('Nothing was saved. '.implode(' ', $shown).($more > 0 ? " And {$more} more." : ''));
        }

        $existing = TeacherAssignment::where('user_id', $teacher->id)
            ->where('academic_year_id', $academicYear->id)
            ->whereIn('class_id', array_column($unique, 'class_id'))
            ->get(['class_id', 'subject_id'])
            ->mapWithKeys(fn (TeacherAssignment $a) => [$a->class_id.':'.$a->subject_id => true]);

        return DB::transaction(function () use ($actor, $teacher, $academicYear, $unique, $existing): array {
            $created = 0;
            $existed = 0;

            foreach ($unique as $key => $pair) {
                if ($existing->has($key)) {
                    $existed++;

                    continue;
                }

                try {
                    // A savepoint keeps a lost unique-key race from spoiling the rest of the save.
                    $assignment = DB::transaction(fn () => TeacherAssignment::create([
                        'user_id' => $teacher->id,
                        'class_id' => $pair['class_id'],
                        'subject_id' => $pair['subject_id'],
                        'academic_year_id' => $academicYear->id,
                    ]));
                } catch (UniqueConstraintViolationException) {
                    $existed++;

                    continue;
                }

                AuditService::log($actor, 'teacher_assignment.created', TeacherAssignment::class, $assignment->id, null, [
                    'user_id' => $teacher->id,
                    'class_id' => $pair['class_id'],
                    'subject_id' => $pair['subject_id'],
                    'academic_year_id' => $academicYear->id,
                ]);
                $created++;
            }

            return ['created' => $created, 'existed' => $existed];
        });
    }
}
