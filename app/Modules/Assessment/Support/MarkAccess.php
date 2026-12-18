<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;

/**
 * Who may enter or view the marks of one class and subject in one academic year. The policy
 * and the grid lists both ask here, so they cannot disagree. Loads once per user and year.
 */
class MarkAccess
{
    /** The year band a deputy enters in; every other secondary class is theirs to view only. */
    private const DEPUTY_BANDS = [
        'deputy_lower_secondary' => ['lower_secondary'],
        'deputy_upper_secondary' => ['igcse', 'a_level'],
    ];

    private bool $permitted;

    private bool $everywhere;

    private bool $viewsSecondary;

    /** @var list<string> */
    private array $bandSections = [];

    /** @var array<int, true> */
    private array $homeroom = [];

    /** @var array<string, true> */
    private array $assigned = [];

    public function __construct(User $user, int $academicYearId)
    {
        $this->permitted = $user->is_active && $user->can('results.save');
        if (! $this->permitted) {
            $this->everywhere = $this->viewsSecondary = false;

            return;
        }

        $deputy = $user->hasRole(array_keys(self::DEPUTY_BANDS));
        $this->everywhere = $user->hasRole(['super_admin', 'admin', 'head_of_secondary'])
            || ($deputy && $user->can('deputy.all_classes'));
        $this->viewsSecondary = $this->everywhere || $deputy;
        foreach (self::DEPUTY_BANDS as $role => $sections) {
            if ($user->hasRole($role)) {
                $this->bandSections = [...$this->bandSections, ...$sections];
            }
        }
        foreach (ClassStaff::where('user_id', $user->id)->where('role', 'homeroom')->pluck('class_id') as $classId) {
            $this->homeroom[(int) $classId] = true;
        }
        foreach (TeacherAssignment::where('user_id', $user->id)->where('academic_year_id', $academicYearId)->get(['class_id', 'subject_id']) as $a) {
            $this->assigned["{$a->class_id}:{$a->subject_id}"] = true;
        }
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canEnter(SchoolClass $class, Subject $subject): bool
    {
        return $this->permitted && (
            $this->everywhere
            || in_array($class->yearGroup->section->code, $this->bandSections, true)
            || isset($this->homeroom[$class->id])
            || isset($this->assigned["{$class->id}:{$subject->id}"])
        );
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canView(SchoolClass $class, Subject $subject): bool
    {
        return $this->canEnter($class, $subject)
            || ($this->viewsSecondary && EntryKinds::level($class->yearGroup->section->code) === 'secondary');
    }
}
