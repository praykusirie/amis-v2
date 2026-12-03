<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Full permission catalog.
     * Key: permission name. Value: array of role names that hold it by default.
     * Idempotency rule:
     *   - A new permission is added to its default roles (if those roles already exist).
     *   - A new role gets its default permissions synced.
     *   - Existing roles: never touched (admin may have changed defaults).
     *
     * @var array<string, string[]>
     */
    private const DEFAULTS = [
        // ── Section & student management ────────────────────────────────────────
        'sections.view' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator', 'admission_officer', 'accountant',
        ],
        'sections.manage' => ['super_admin', 'admin'],
        'students.view' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher', 'admission_officer',
        ],
        'students.subject_assign' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'stream_transfer.manage' => ['super_admin', 'admin', 'head_of_primary'],
        'rollover.manage' => ['super_admin', 'admin'],
        'management.assign_users' => ['super_admin', 'admin'],
        'subjects.assign' => ['super_admin', 'admin'],

        // ── Homeroom & teaching ──────────────────────────────────────────────────
        'homeroom.assign' => ['super_admin', 'admin', 'head_of_primary'],
        'homeroom.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'teaching_load.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],

        // ── Results & reports ───────────────────────────────────────────────────
        'results.save' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
        ],
        'result_entry_sub_windows' => ['super_admin', 'admin'],
        'reports.generate' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
        ],

        // ── Attendance ──────────────────────────────────────────────────────────
        'attendance.edit' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
        ],
        'attendance.view' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'attendance.daily.view' => [
            'super_admin', 'admin', 'head_of_primary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],

        // ── Examinations ────────────────────────────────────────────────────────
        'examinations.submit' => [
            'super_admin', 'admin',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
        ],
        'examinations.review' => ['super_admin', 'admin', 'exam_reviewer'],
        'examinations.print' => ['super_admin', 'admin', 'print_coordinator'],
        'examinations.edit_copies' => ['super_admin', 'admin', 'print_coordinator'],

        // ── Trash & recycling ───────────────────────────────────────────────────
        'trash.restore' => ['super_admin', 'admin'],
        'trash.purge' => ['super_admin'],           // super_admin ONLY — never grant to others

        // ── Messaging ───────────────────────────────────────────────────────────
        'sms.send' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'sms.center' => ['super_admin', 'admin'],
        'sms.audit.all' => ['super_admin', 'admin'],
        'sms.manage' => ['super_admin'],            // super_admin ONLY — never grant to others

        // ── Files ───────────────────────────────────────────────────────────────
        'files.download' => [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator', 'admission_officer', 'accountant',
        ],

        // ── Deputy class access ─────────────────────────────────────────────────
        'deputy.all_classes' => [
            'super_admin', 'admin',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
    ];

    /**
     * All 14 roles in the system (order matters for display, not logic).
     */
    private const ROLES = [
        'super_admin',
        'admin',
        'head_of_primary',
        'head_of_secondary',
        'deputy_lower_secondary',
        'deputy_upper_secondary',
        'homeroom_teacher',
        'assistant_teacher',
        'subject_teacher',
        'exam_reviewer',
        'print_coordinator',
        'admission_officer',
        'accountant',
        'parent',           // no permissions, no section scope
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // ── 1. Create permissions; for each NEW permission, add it to its default roles ──
        $newPermissions = [];
        foreach (array_keys(self::DEFAULTS) as $name) {
            [$permission, $created] = $this->firstOrCreatePermission($name);
            if ($created) {
                $newPermissions[$name] = $permission;
            }
        }

        // ── 2. Create roles; for each NEW role, sync its full set of default permissions ──
        $newRoles = [];
        foreach (self::ROLES as $name) {
            [$role, $created] = $this->firstOrCreateRole($name);
            if ($created) {
                $newRoles[$name] = $role;
            }
        }

        // ── 3. For new permissions: assign to any already-existing default roles ──
        foreach ($newPermissions as $name => $permission) {
            $defaultRoles = self::DEFAULTS[$name] ?? [];
            foreach ($defaultRoles as $roleName) {
                $role = Role::findByName($roleName);
                if (! $role->hasPermissionTo($name)) {
                    $role->givePermissionTo($permission);
                }
            }
        }

        // ── 4. For new roles: sync the full default permission set ───────────────
        foreach ($newRoles as $name => $role) {
            $permNames = $this->defaultPermissionsFor($name);
            if (! empty($permNames)) {
                $role->syncPermissions(Permission::whereIn('name', $permNames)->get());
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array{Permission, bool}
     */
    private function firstOrCreatePermission(string $name): array
    {
        $existing = Permission::where('name', $name)->first();
        if ($existing) {
            return [$existing, false];
        }

        return [Permission::create(['name' => $name]), true];
    }

    /**
     * @return array{Role, bool}
     */
    private function firstOrCreateRole(string $name): array
    {
        $existing = Role::where('name', $name)->first();
        if ($existing) {
            return [$existing, false];
        }

        return [Role::create(['name' => $name]), true];
    }

    /**
     * Returns the default permission names for a role, derived from DEFAULTS.
     *
     * @return string[]
     */
    private function defaultPermissionsFor(string $roleName): array
    {
        return array_keys(array_filter(
            self::DEFAULTS,
            fn (array $roles) => in_array($roleName, $roles, true)
        ));
    }
}
