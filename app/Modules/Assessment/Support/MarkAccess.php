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
 * Secondary: leaders, year band and assignments may enter; a homeroom teacher enters only the subjects assigned to them and
 * may VIEW every subject's marks of their own class (they need them for the comments). Primary: leaders and assignments only;
 * homeroom and assistant teachers gain absence marking, not subjects.
 */
class MarkAccess
{
    /** The year band a deputy enters in; every other secondary class is theirs to view only. */
    public const DEPUTY_BANDS = [
        'deputy_lower_secondary' => ['lower_secondary'],
        'deputy_upper_secondary' => ['igcse', 'a_level'],
    ];

    private bool $permitted;

    private bool $everywhere;

    private bool $viewsSecondary;

    private bool $primaryLeader = false;

    /** @var array<int, true> */
    private array $staffOfClass = [];

    /** @var list<string> */
    private array $bandSections = [];

    /** @var array<int, true> */
    private array $homeroom = [];

    /** @var array<string, true> */
    private array $assigned = [];

    /** @var array<int, true> classes with at least one subject assignment */
    private array $assignedClasses = [];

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
        $this->primaryLeader = $user->hasRole(['super_admin', 'admin', 'head_of_primary']);
        foreach (self::DEPUTY_BANDS as $role => $sections) {
            if ($user->hasRole($role)) {
                $this->bandSections = [...$this->bandSections, ...$sections];
            }
        }
        foreach (ClassStaff::where('user_id', $user->id)->get(['class_id', 'role']) as $staff) {
            $this->staffOfClass[(int) $staff->class_id] = true;
            if ($staff->role === 'homeroom') {
                $this->homeroom[(int) $staff->class_id] = true;
            }
        }
        foreach (TeacherAssignment::where('user_id', $user->id)->where('academic_year_id', $academicYearId)->get(['class_id', 'subject_id']) as $a) {
            $this->assigned["{$a->class_id}:{$a->subject_id}"] = true;
            $this->assignedClasses[(int) $a->class_id] = true;
        }
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canEnter(SchoolClass $class, Subject $subject): bool
    {
        if ($this->isPrimary($class)) {
            return $this->canEnterPrimary($class, $subject);
        }

        return $this->permitted && (
            $this->everywhere
            || in_array($class->yearGroup->section->code, $this->bandSections, true)
            || isset($this->assigned["{$class->id}:{$subject->id}"])
        );
    }

    /**
     * Whether the user may enter marks for at least one subject of the class. Every page and save still asks canEnter / canView.
     * The homeroom rule (view all subjects of the own class, enter only assigned ones) lives only in canEnter, canView and here.
     *
     * @param  SchoolClass  $class  with yearGroup.section loaded
     */
    public function entersAnythingIn(SchoolClass $class): bool
    {
        if (! $this->permitted) {
            return false;
        }
        if ($this->isPrimary($class)) {
            return $this->primaryLeader || isset($this->assignedClasses[$class->id]);
        }

        return $this->everywhere
            || in_array($class->yearGroup->section->code, $this->bandSections, true)
            || isset($this->assignedClasses[$class->id]);
    }

    /** Whether the Marks screen has anything to show for the class: entering, or the read-only overview of a homeroom class or a deputy's other classes. @param  SchoolClass  $class  with yearGroup.section loaded */
    public function viewsAnythingIn(SchoolClass $class): bool
    {
        if (! $this->permitted) {
            return false;
        }

        return $this->entersAnythingIn($class)
            || (EntryKinds::level($class->yearGroup->section->code) === 'secondary' && ($this->viewsSecondary || isset($this->homeroom[$class->id])));
    }

    /** Primary numeric marks and CPA ratings: the primary leaders, or the assigned class and subject pair. @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canEnterPrimary(SchoolClass $class, Subject $subject): bool
    {
        return $this->permitted && $this->isPrimary($class)
            && ($this->primaryLeader || isset($this->assigned["{$class->id}:{$subject->id}"]));
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canView(SchoolClass $class, Subject $subject): bool
    {
        return $this->canEnter($class, $subject)
            || ($this->permitted && EntryKinds::level($class->yearGroup->section->code) === 'secondary'
                && ($this->viewsSecondary || isset($this->homeroom[$class->id])));
    }

    /** Early Years skill ratings: the homeroom or assistant of the class, and the primary leaders. Subject assignments give nothing here. @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canRateSkills(SchoolClass $class): bool
    {
        return $this->permitted && $this->isPrimary($class) && ($this->primaryLeader || isset($this->staffOfClass[$class->id]));
    }

    /** Primary absence: the homeroom or assistant of the class, and the primary leaders. */
    public function canMarkAbsence(SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');

        return $this->permitted && $this->isPrimary($class) && ($this->primaryLeader || isset($this->staffOfClass[$class->id]));
    }

    /**
     * The whole-report comment: the homeroom or assistant of the class, and the leaders of its level (primary leaders,
     * or secondary leaders and the deputy of the year band). Subject assignments give nothing here.
     *
     * @param  SchoolClass  $class  with yearGroup.section loaded
     */
    public function canWriteOverallComment(SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');
        if (! $this->permitted) {
            return false;
        }
        if ($this->isPrimary($class)) {
            return $this->primaryLeader || isset($this->staffOfClass[$class->id]);
        }

        return $this->everywhere
            || in_array($class->yearGroup->section->code, $this->bandSections, true)
            || isset($this->staffOfClass[$class->id]);
    }

    private function isPrimary(SchoolClass $class): bool
    {
        return EntryKinds::level($class->yearGroup->section->code) === 'primary';
    }
}
