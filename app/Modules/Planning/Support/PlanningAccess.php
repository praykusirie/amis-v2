<?php

namespace App\Modules\Planning\Support;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;

/**
 * Who may write, read and decide the scheme of work of one class and subject in one academic year. The policy, the list and the actions all
 * ask here, so they cannot disagree. Modelled on MarkAccess: the same deputy bands, the same "assigned pairs only" rule for teachers.
 * Writing: a teacher assigned to the pair (a homeroom teacher only for subjects assigned to them), the head of the level, an admin. Never a
 * deputy (they review and approve) and never an assistant. Deciding: admin, the head of the level, a deputy inside the band.
 */
final class PlanningAccess
{
    private bool $manage;

    private bool $view;

    private bool $approve;

    private bool $admin;

    private bool $headPrimary;

    private bool $headSecondary;

    private bool $deputyAll;

    /** @var list<string> */
    private array $bandSections = [];

    /** @var array<string, true> */
    private array $assigned = [];

    public function __construct(User $user, int $academicYearId)
    {
        $active = $user->is_active;
        $this->manage = $active && $user->can('planning.manage');
        $this->view = $active && $user->can('planning.view');
        $this->approve = $active && $user->can('planning.approve');
        $this->admin = $user->hasRole(['super_admin', 'admin']);
        $this->headPrimary = $this->admin || $user->hasRole('head_of_primary');
        $this->headSecondary = $this->admin || $user->hasRole('head_of_secondary');
        $deputy = $user->hasRole(array_keys(MarkAccess::DEPUTY_BANDS));
        $this->deputyAll = $deputy && $user->can('deputy.all_classes');
        foreach (MarkAccess::DEPUTY_BANDS as $role => $sections) {
            if ($user->hasRole($role)) {
                $this->bandSections = [...$this->bandSections, ...$sections];
            }
        }
        if ($this->manage) {
            foreach (TeacherAssignment::where('user_id', $user->id)->where('academic_year_id', $academicYearId)->get(['class_id', 'subject_id']) as $a) {
                $this->assigned["{$a->class_id}:{$a->subject_id}"] = true;
            }
        }
    }

    /** One instance per user, year and request. */
    public static function for(User $user, int $academicYearId): self
    {
        $request = request();
        $key = "planning_access.{$user->id}.{$academicYearId}";
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, new self($user, $academicYearId));
        }

        return $request->attributes->get($key);
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canWrite(SchoolClass $class, Subject $subject): bool
    {
        return $this->manage && ($this->leadsLevel($class) || isset($this->assigned["{$class->id}:{$subject->id}"]));
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canView(SchoolClass $class, Subject $subject): bool
    {
        return $this->view && ($this->canWrite($class, $subject) || $this->inLeaderScope($class));
    }

    /** Approve, reject or reopen in this class: admin, the head of its level, a deputy inside the band. @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canDecide(SchoolClass $class): bool
    {
        return $this->approve && $this->inLeaderScope($class);
    }

    /** True for anyone who may decide in at least one class (admin, a head, a deputy with a band). The overview page asks this; each pair still asks canDecide. */
    public function decidesAnywhere(): bool
    {
        return $this->approve && ($this->headPrimary || $this->headSecondary || $this->deputyAll || $this->bandSections !== []);
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    private function leadsLevel(SchoolClass $class): bool
    {
        return $this->headsLevelOf($class->yearGroup->section->code);
    }

    private function headsLevelOf(string $sectionCode): bool
    {
        return EntryKinds::level($sectionCode) === 'primary' ? $this->headPrimary : $this->headSecondary;
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    private function inLeaderScope(SchoolClass $class): bool
    {
        return $this->leadsSection($class->yearGroup->section->code);
    }

    /** Admin, the head of the section's level, or a deputy whose band holds it. */
    public function leadsSection(string $sectionCode): bool
    {
        return $this->headsLevelOf($sectionCode)
            || (EntryKinds::level($sectionCode) === 'secondary' && ($this->deputyAll || in_array($sectionCode, $this->bandSections, true)));
    }
}
