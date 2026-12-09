<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssignClassStaffAction
{
    /** @var array<string, string> Maps class-staff role values to their spatie role names. */
    private const SPATIE_ROLE_MAP = ['homeroom' => 'homeroom_teacher', 'assistant' => 'assistant_teacher'];

    /**
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(User $actor, SchoolClass $class, User $teacher, string $role): ClassStaff
    {
        Gate::forUser($actor)->authorize('create', ClassStaff::class);

        $this->validateRole($role);
        $this->validateTeacher($teacher);
        $this->validateClassSection($actor, $class);

        return DB::transaction(function () use ($actor, $class, $teacher, $role): ClassStaff {
            // Lock the class_staff rows for this class to prevent concurrent homeroom assignments.
            ClassStaff::where('class_id', $class->id)->lockForUpdate()->get();

            if ($role === 'homeroom') {
                // At most one homeroom per class (also enforced by DB unique index on homeroom_class_slot).
                if (ClassStaff::where('class_id', $class->id)->where('role', 'homeroom')->exists()) {
                    throw new \InvalidArgumentException('This class already has a homeroom teacher.');
                }

                // A teacher may be homeroom for at most one class.
                if (ClassStaff::where('user_id', $teacher->id)->where('role', 'homeroom')->exists()) {
                    throw new \InvalidArgumentException('This teacher is already a homeroom teacher for another class.');
                }
            }

            $classStaff = ClassStaff::create([
                'class_id' => $class->id,
                'user_id' => $teacher->id,
                'role' => $role,
            ]);

            // Add the matching spatie role if the teacher does not already hold it.
            // Called directly (not via AssignRoleAction) because heads are not admin-level
            // but do hold homeroom.assign permission; the assignment itself is already authorized.
            $spatiRole = self::SPATIE_ROLE_MAP[$role];
            if (! $teacher->hasRole($spatiRole)) {
                $teacher->assignRole($spatiRole);
                AuditService::log(
                    $actor,
                    'role.assigned',
                    User::class,
                    $teacher->id,
                    ['roles' => $teacher->getRoleNames()->diff([$spatiRole])->values()->toArray()],
                    ['roles' => $teacher->fresh()->getRoleNames()->toArray()],
                );
            }

            AuditService::log(
                $actor,
                'class_staff.assigned',
                ClassStaff::class,
                $classStaff->id,
                null,
                ['class_id' => $class->id, 'user_id' => $teacher->id, 'role' => $role],
            );

            return $classStaff;
        });
    }

    private function validateRole(string $role): void
    {
        if (! array_key_exists($role, self::SPATIE_ROLE_MAP)) {
            throw new \InvalidArgumentException("Invalid class staff role: {$role}.");
        }
    }

    private function validateTeacher(User $teacher): void
    {
        if (! $teacher->is_active) {
            throw new \InvalidArgumentException('The teacher account is not active.');
        }

        // Refuse parent-only accounts (no staff-type role).
        if (! $teacher->roles()->whereNotIn('name', ['parent'])->exists()) {
            throw new \InvalidArgumentException('The user does not hold a staff-type role.');
        }
    }

    private function validateClassSection(User $actor, SchoolClass $class): void
    {
        if ($actor->hasRole(['super_admin', 'admin'])) {
            return;
        }

        $class->loadMissing('yearGroup');
        $classSectionId = $class->yearGroup?->section_id;
        $userSectionIds = $actor->sections()->pluck('sections.id');

        if ($classSectionId === null || ! $userSectionIds->contains($classSectionId)) {
            throw new \InvalidArgumentException('You do not have access to this class section.');
        }
    }
}
