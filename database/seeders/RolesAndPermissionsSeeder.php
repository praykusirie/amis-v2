<?php

namespace Database\Seeders;

use App\Modules\Identity\Support\RoleSettingsBackfill;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Full permission catalog.
     * Key: permission name. Value: roles that hold it by default.
     *
     * Rules:
     *   - super_admin is in every list (it holds everything).
     *   - admin is in every list except trash.purge and sms.manage.
     *   - trash.purge and sms.manage: super_admin ONLY — refused on grant to others.
     *   - deputy.all_classes, files.download, sms.center, sms.audit.all:
     *     never a default below admin.
     *   - result_entry_sub_windows, sections.manage, users.edit_others, subjects.assign,
     *     management.assign_users, stream_transfer.manage, rollover.manage:
     *     super_admin and admin only.
     *
     * Idempotency:
     *   - New permission → add to existing default roles (never to roles that already exist
     *     with their own permission set).
     *   - New role → sync full defaults once.
     *   - Existing role → never touched (admin may have changed defaults).
     *
     * @var array<string, string[]>
     */
    private const DEFAULTS = [
        // ── Students ────────────────────────────────────────────────────────────
        'students.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'admission_officer', 'accountant',
        ],
        'students.add' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
            'admission_officer',
        ],
        'students.edit' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
            'admission_officer',
        ],
        'students.delete' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'students.photo' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher',
            'admission_officer',
        ],
        'students.subjects.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'students.subject_assign' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],

        // ── Results ─────────────────────────────────────────────────────────────
        'results.save' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
        ],
        'result_entry_sub_windows' => ['super_admin', 'admin'],

        // ── Reports ─────────────────────────────────────────────────────────────
        // reports.generate from homeroom/assistant role only works for primary/early-years
        // classes (open item: enforced when classes exist — task 1.6; direct grant allows secondary).
        'reports.generate' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
            // subject_teacher is intentionally excluded: spec does not give them reports.generate
        ],
        // Approve, publish, unpublish and withdraw approval of report cards (4d). Deputies are limited to their band by ReportScope.
        'reports.approve' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        // Report branding and settings: logos, stamp, head signatures, head names, motto (4b). Same holders as branding.manage.
        'reports.templates.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'reports.twm_toggle' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],

        // ── Management & user admin ──────────────────────────────────────────────
        'rules.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'users.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'users.edit_others' => ['super_admin', 'admin'],
        'settings.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'branding.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'management.assign_users' => ['super_admin', 'admin'],

        // ── Homeroom & teaching load ─────────────────────────────────────────────
        'homeroom.assign' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'homeroom.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],
        'teaching_load.manage' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],

        // ── Classes & subjects ───────────────────────────────────────────────────
        'classes.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant',
        ],
        'classes.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'year_groups.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant',
        ],
        'year_groups.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'subjects.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'subjects.assign' => ['super_admin', 'admin'],

        // ── Admissions ───────────────────────────────────────────────────────────
        'admission.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'admission_officer',
        ],
        'admission.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'admission_officer',
        ],
        'admission.review' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],

        // ── Attendance ───────────────────────────────────────────────────────────
        'attendance.daily.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
            'admission_officer',
        ],
        // attendance.daily.manage may also be granted to admission_officer by admin
        'attendance.daily.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
        ],

        // ── SIS ──────────────────────────────────────────────────────────────────
        'manage_student_sis_data' => ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'],

        // ── Trash & recycling ────────────────────────────────────────────────────
        'trash.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'trash.restore' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'trash.purge' => ['super_admin'],    // super_admin ONLY — refused on grant/role-default to others

        // ── Planning ─────────────────────────────────────────────────────────────
        'planning.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'subject_teacher',
        ],
        'planning.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'homeroom_teacher', 'subject_teacher',
            // deputies have manage_all/approve but NOT manage
        ],
        'planning.manage_all' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'planning.approve' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],

        // ── Finance ──────────────────────────────────────────────────────────────
        'accounts.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'accountant',
        ],
        'parents.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'admission_officer', // activates parent accounts (7a-1); guardians.manage is already theirs. The accountant does not (owner, 2026-12-30)
        ],

        // ── Messaging ────────────────────────────────────────────────────────────
        'sms.send' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'accountant',
        ],
        'sms.center' => ['super_admin', 'admin'],  // never below admin
        'sms.audit.all' => ['super_admin', 'admin'],  // never below admin
        'sms.manage' => ['super_admin'],            // super_admin ONLY — refused on grant/role-default

        // ── Files ────────────────────────────────────────────────────────────────
        'files.download' => ['super_admin', 'admin'],  // never below admin (v1 can_download)

        // ── Deputy class access ──────────────────────────────────────────────────
        'deputy.all_classes' => ['super_admin', 'admin'],  // never below admin

        // ── Examinations ─────────────────────────────────────────────────────────
        'examinations.submit' => [
            'super_admin', 'admin',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
        ],
        'examinations.review' => ['super_admin', 'admin', 'head_of_primary', 'exam_reviewer'],
        'examinations.windows.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        'examinations.print' => ['super_admin', 'admin', 'print_coordinator'],
        'examinations.edit_copies' => ['super_admin', 'admin', 'print_coordinator'],

        // ── Sections ─────────────────────────────────────────────────────────────
        'sections.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant',
        ],
        'sections.manage' => ['super_admin', 'admin'],

        // ── Academic years ────────────────────────────────────────────────────────
        'academic_years.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant',
        ],
        'academic_years.manage' => ['super_admin', 'admin'],

        // ── Terms ─────────────────────────────────────────────────────────────────
        'terms.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant',
        ],
        'terms.manage' => ['super_admin', 'admin'],

        // ── Level terms ───────────────────────────────────────────────────────────
        'level_terms.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher',
            'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant',
        ],
        // LevelTermPolicy also enforces section-scoping on top of this permission
        'level_terms.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],

        // ── Admin/super_admin-only operations ────────────────────────────────────
        'stream_transfer.manage' => ['super_admin', 'admin'],
        'rollover.manage' => ['super_admin', 'admin'],

        // ── Staff management ──────────────────────────────────────────────────
        'staff.view' => ['super_admin', 'admin'],
        'staff.manage' => ['super_admin', 'admin'],

        // ── Access management (task 2.2) ──────────────────────────────────────
        'roles.manage' => ['super_admin', 'admin'],
        'permissions.user.manage' => ['super_admin', 'admin'],
        // Limited to three teaching roles within the holder's own sections.
        'staff.roles.assign_limited' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        // Heads and deputies may give or take away extra permissions for staff below them in their own sections (only ones they hold).
        'staff.permissions.grant_below' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
        // Heads and deputies may give or take away sections for staff below them (only sections they look after themselves).
        'staff.sections.assign_below' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],

        // ── Guardians ─────────────────────────────────────────────────────────
        // guardians.* is separate from the v1 parents.manage permission, which
        // was for the parent portal (parent_accounts). guardians.* covers the
        // SIS contact records and their linkage to students.
        'guardians.view' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher',
            // subject_teacher excluded: class assignments don't exist until task 1.6
            'admission_officer', 'accountant',
        ],
        'guardians.manage' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
            'admission_officer',
        ],

        // ── Student leave workflow ────────────────────────────────────────────
        'students.leave.request' => [
            'super_admin', 'admin',
            'homeroom_teacher', 'assistant_teacher',
        ],
        // Heads and deputies approve only for students in their own sections (policy enforces it).
        'students.leave.approve' => [
            'super_admin', 'admin',
            'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary',
        ],
    ];

    /**
     * All 14 canonical roles (order: seniority, then alphabetical within tier).
     */
    public const BUILT_IN_ROLES = [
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

        // ── 1. Create permissions; track which ones are new ──────────────────────
        $newPermissions = [];
        foreach (array_keys(self::DEFAULTS) as $name) {
            [$permission, $created] = $this->firstOrCreatePermission($name);
            if ($created) {
                $newPermissions[$name] = $permission;
            }
        }

        // ── 2. Create roles; track which ones are new ────────────────────────────
        $newRoles = [];
        foreach (self::BUILT_IN_ROLES as $name) {
            [$role, $created] = $this->firstOrCreateRole($name);
            if ($created) {
                $newRoles[$name] = $role;
            }
        }

        // ── 3. New permission → add to already-existing default roles ────────────
        //    Roles created in this run are skipped: step 4 syncs their full defaults.
        foreach ($newPermissions as $name => $permission) {
            foreach (self::DEFAULTS[$name] as $roleName) {
                $role = Role::where('name', $roleName)->first();
                if ($role && ! isset($newRoles[$roleName]) && ! $role->hasPermissionTo($name)) {
                    $role->givePermissionTo($permission);
                }
            }
        }

        // ── 4. New role → sync its full default permission set once ──────────────
        foreach ($newRoles as $name => $role) {
            $permNames = $this->defaultPermissionsFor($name);
            if (! empty($permNames)) {
                $role->syncPermissions(Permission::whereIn('name', $permNames)->get());
            }
        }

        // ── 5. Ladder settings (level, "managers may assign") for any role that has none yet ──
        RoleSettingsBackfill::run();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array{Permission, bool} */
    private function firstOrCreatePermission(string $name): array
    {
        $existing = Permission::where('name', $name)->first();
        if ($existing) {
            return [$existing, false];
        }

        return [Permission::create(['name' => $name]), true];
    }

    /** @return array{Role, bool} */
    private function firstOrCreateRole(string $name): array
    {
        $existing = Role::where('name', $name)->first();
        if ($existing) {
            return [$existing, false];
        }

        return [Role::create(['name' => $name]), true];
    }

    /**
     * Default permission names for a role, derived from DEFAULTS.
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
