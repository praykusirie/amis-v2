<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;

/** What the phases share: the school, and the rows made so far. */
final class DemoContext
{
    public User $admin;

    public AcademicYear $year;

    /** @var array<string, SchoolClass> display name => class, with yearGroup.section */
    public array $classes = [];

    /** @var array<int, Student> pupil number => student */
    public array $students = [];

    /** @var array<string, User> staff key ('head.primary', 'teacher01', ...) => user */
    public array $staff = [];

    /** @var array<string, array<int, Subject>> class name => subjects taught there, by id */
    public array $classSubjects = [];

    /** @var array<string, array<int, User>> class name => subject id => teacher */
    public array $teaching = [];

    /** @var array<string, User> class name => homeroom teacher */
    public array $homeroom = [];

    /** @var array<int, array<int, true>> optional subject id => pupil ids */
    public array $takes = [];

    /** @var list<string> files written to the private disk, removed again if the run fails */
    public array $files = [];

    public function __construct(public readonly DemoSchool $school) {}

    /** @return list<int> student ids of a class as first enrolled */
    public function pupils(string $class): array
    {
        $ids = [];
        foreach ($this->school->classOfPupil() as $i => $name) {
            if ($name === $class) {
                $ids[] = $this->students[$i]->id;
            }
        }

        return $ids;
    }

    /** @return list<int> pupils of the class who take the subject */
    public function takers(string $class, Subject $subject): array
    {
        $ids = $this->pupils($class);

        return $subject->is_optional ? array_values(array_filter($ids, fn (int $id) => isset($this->takes[$subject->id][$id]))) : $ids;
    }

    public function section(string $class): string
    {
        return $this->classes[$class]->yearGroup->section->code;
    }

    public function term(int $order): Term
    {
        return Term::where('academic_year_id', $this->year->id)->where('sort_order', $order)->firstOrFail();
    }

    public function levelTerm(int $order, string $level): LevelTerm
    {
        return LevelTerm::where('term_id', $this->term($order)->id)->where('level', $level)->firstOrFail();
    }

    /** A stable number for a key, so a second school is the same school. */
    public static function pick(string $key, int $modulo): int
    {
        return crc32($key) % $modulo;
    }

    /** @param  array<string, int|string>  $counts  one audit event for a batch written directly */
    public function audit(string $action, string $entity, array $counts): void
    {
        AuditService::log($this->admin, $action, $entity, 'demo', null, $counts);
    }
}
