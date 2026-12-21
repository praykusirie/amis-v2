<?php

namespace App\Modules\Reporting\Support;

use App\Models\User;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;

/**
 * Which classes, and which subjects of them, a user may read in Reports. Computed on the server for every request;
 * hiding a menu or a dropdown option is never the control. Admins see all; heads their sections; deputies their band
 * (all secondary only with deputy.all_classes); homeroom and assistant teachers the whole of their own classes;
 * subject teachers only the class and subject pairs assigned to them in that academic year.
 */
final class ReportScope
{
    private const SECONDARY = ['lower_secondary', 'igcse', 'a_level'];

    /**
     * @param  array<int, list<int>|null>  $classes  class id => subject ids, or null for every subject
     */
    private function __construct(private readonly bool $everything, private readonly array $classes, public readonly bool $leader) {}

    /**
     * @param  int|null  $academicYearId  null = teaching assignments of any year (only to offer options; each report re-checks for its own year)
     * @param  list<string>  $schoolWideRoles  extra roles that already see every student on the Students page
     */
    public static function for(User $user, ?int $academicYearId, array $schoolWideRoles = []): self
    {
        if (! $user->is_active) {
            return new self(false, [], false);
        }
        if ($user->hasRole(['super_admin', 'admin', ...$schoolWideRoles])) {
            return new self(true, [], true);
        }

        $classes = [];
        $leader = $user->hasRole(['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']);
        $sectionIds = $user->hasRole(['head_of_primary', 'head_of_secondary']) ? $user->sections()->pluck('sections.id')->all() : [];

        if ($user->hasRole(array_keys(MarkAccess::DEPUTY_BANDS))) {
            $codes = $user->can('deputy.all_classes') ? self::SECONDARY : [];
            foreach (MarkAccess::DEPUTY_BANDS as $role => $band) {
                if ($user->hasRole($role)) {
                    $codes = [...$codes, ...$band];
                }
            }
            $sectionIds = [...$sectionIds, ...Section::whereIn('code', $codes)->pluck('id')->all()];
        }

        if ($sectionIds !== []) {
            $yearGroups = YearGroup::whereIn('section_id', $sectionIds)->select('id');
            foreach (SchoolClass::whereIn('year_group_id', $yearGroups)->pluck('id') as $id) {
                $classes[(int) $id] = null;
            }
        }

        foreach (ClassStaff::where('user_id', $user->id)->pluck('class_id') as $id) {
            $classes[(int) $id] = null;
        }

        $assignments = TeacherAssignment::where('user_id', $user->id)
            ->when($academicYearId !== null, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get(['class_id', 'subject_id']);
        foreach ($assignments as $a) {
            $id = (int) $a->class_id;
            if (! array_key_exists($id, $classes)) {
                $classes[$id] = [];
            }
            if ($classes[$id] !== null) {
                $classes[$id][] = (int) $a->subject_id;
            }
        }

        return new self(false, $classes, $leader);
    }

    public function allowsClass(int $classId): bool
    {
        return $this->everything || array_key_exists($classId, $this->classes);
    }

    /** True when the user may read every subject of the class (leaders, homeroom, assistant). */
    public function allSubjects(int $classId): bool
    {
        return $this->everything || (array_key_exists($classId, $this->classes) && $this->classes[$classId] === null);
    }

    /** @return list<int>|null null = every subject */
    public function subjectIds(int $classId): ?array
    {
        if ($this->everything) {
            return null;
        }

        return array_key_exists($classId, $this->classes) ? $this->classes[$classId] : [];
    }

    public function allowsSubject(int $classId, int $subjectId): bool
    {
        $ids = $this->subjectIds($classId);

        return $this->allowsClass($classId) && ($ids === null || in_array($subjectId, $ids, true));
    }

    /** @return list<int>|null null = every class */
    public function classIds(): ?array
    {
        return $this->everything ? null : array_map('intval', array_keys($this->classes));
    }

    /** True when the person sees only their own teaching rows (not a leader, not an admin). */
    public function ownRowsOnly(): bool
    {
        return ! $this->everything && ! $this->leader;
    }
}
