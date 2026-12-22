<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Support\Collection;

/**
 * Who may see and who may record the register of one class. The policy and the page list both ask here, so they cannot disagree.
 * Record: attendance.daily.manage AND (admin or super_admin, a class_staff row for the class, or a head of that class's section, or a deputy of its band). Reception only views.
 */
class AttendanceAccess
{
    /** Roles that see every class (view only). Owner to confirm: v1 let this role record too. Changing it is this line plus a matrix row. */
    public const VIEW_ALL_ROLES = ['admission_officer'];

    private const ADMINS = ['super_admin', 'admin'];

    /** @var array<int, bool>|null */
    private ?array $staffOf = null;

    /** @var list<string>|null */
    private ?array $leaderSections = null;

    /** @var array<string, bool> */
    private array $permitted = [];

    public function __construct(private User $user) {}

    /** Record, backfill or clear the register of this class: admins, its class staff, and a head inside their own sections. */
    public function canRecord(SchoolClass $class): bool
    {
        return $this->user->is_active && $this->permits('attendance.daily.manage')
            && ($this->isAdmin() || isset($this->staffOf()[$class->id]) || $this->headOf($class) || $this->deputyOf($class));
    }

    /** A head records for the classes of the sections they are assigned (a class teacher may be away). Deputies are not heads here. @param  SchoolClass  $class  with yearGroup.section loaded */
    private function headOf(SchoolClass $class): bool
    {
        return $this->user->hasRole(['head_of_primary', 'head_of_secondary'])
            && in_array($class->yearGroup->section->code, $this->user->sections()->pluck('sections.code')->all(), true);
    }

    /** A deputy records for the classes of their band, like marks entry; deputy.all_classes widens it to every secondary class. @param  SchoolClass  $class  with yearGroup.section loaded */
    private function deputyOf(SchoolClass $class): bool
    {
        $code = $class->yearGroup->section->code;
        foreach (MarkAccess::DEPUTY_BANDS as $role => $band) {
            if ($this->user->hasRole($role) && ($this->permits('deputy.all_classes') ? in_array($code, ['lower_secondary', 'igcse', 'a_level'], true) : in_array($code, $band, true))) {
                return true;
            }
        }

        return false;
    }

    /** Change a row that was already recorded on an earlier day (with a reason). */
    public function canCorrectPast(): bool
    {
        return $this->user->is_active && $this->permits('attendance.daily.manage') && $this->isAdmin();
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function canView(SchoolClass $class): bool
    {
        if (! $this->user->is_active || ! $this->permits('attendance.daily.view')) {
            return false;
        }

        return $this->isAdmin()
            || $this->user->hasRole(self::VIEW_ALL_ROLES)
            || isset($this->staffOf()[$class->id])
            || in_array($class->yearGroup->section->code, $this->leaderSections(), true);
    }

    public function canManageClosures(): bool
    {
        return $this->user->is_active && $this->permits('attendance.daily.manage') && $this->isAdmin();
    }

    /** @return Collection<int, SchoolClass> active classes this person may open, in year order */
    public function classes(): Collection
    {
        return SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            ->filter(fn (SchoolClass $c) => $this->canView($c))
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->section_id, $c->yearGroup->sort_order, $c->stream])->values();
    }

    /** One permission lookup per person, not one per class: the revoke check behind can() is a query, and the dashboard asks about every class. */
    private function permits(string $permission): bool
    {
        return $this->permitted[$permission] ??= $this->user->can($permission);
    }

    private function isAdmin(): bool
    {
        return $this->user->hasRole(self::ADMINS);
    }

    /** @return array<int, bool> */
    private function staffOf(): array
    {
        return $this->staffOf ??= ClassStaff::where('user_id', $this->user->id)->pluck('class_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** @return list<string> section codes a head or deputy views */
    private function leaderSections(): array
    {
        if ($this->leaderSections !== null) {
            return $this->leaderSections;
        }
        $codes = [];
        if ($this->user->hasRole(['head_of_primary', 'head_of_secondary'])) {
            $codes = $this->user->sections()->pluck('sections.code')->all();
        }
        foreach (MarkAccess::DEPUTY_BANDS as $role => $band) {
            if ($this->user->hasRole($role)) {
                $codes = [...$codes, ...$band];
            }
        }
        if ($this->user->hasRole(['deputy_lower_secondary', 'deputy_upper_secondary']) && $this->permits('deputy.all_classes')) {
            $codes = [...$codes, 'early_years', 'primary', 'lower_secondary', 'igcse', 'a_level'];
        }

        return $this->leaderSections = $codes;
    }
}
