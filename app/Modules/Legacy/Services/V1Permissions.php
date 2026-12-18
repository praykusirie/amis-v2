<?php

namespace App\Modules\Legacy\Services;

/** What a v1 account could do, to be compared with v2 role defaults. [V1:includes/permissions.php:146-191, 256-321] */
class V1Permissions
{
    /** [V1:includes/permissions.php:146-191 USER_PERM_DEFAULTS] */
    public const ROLE_DEFAULTS = [
        'head_of_secondary' => ['students.add', 'students.edit', 'students.delete', 'students.photo', 'results.save', 'reports.generate', 'rules.manage', 'users.manage', 'settings.manage', 'homeroom.assign', 'branding.manage', 'classes.manage', 'subjects.manage', 'students.subjects.manage', 'admission.view', 'admission.manage', 'admission.review', 'attendance.daily.view', 'attendance.daily.manage', 'manage_student_sis_data', 'trash.view', 'trash.restore', 'planning.view', 'planning.manage', 'planning.manage_all', 'planning.approve', 'reports.twm_toggle', 'accounts.manage', 'parents.manage'],
        'admission_officer' => ['admission.view', 'admission.manage', 'attendance.daily.view', 'attendance.daily.manage', 'manage_student_sis_data'],
        'deputy_lower_secondary' => ['students.add', 'students.edit', 'students.delete', 'students.photo', 'results.save', 'reports.generate', 'students.subject_assign', 'students.subjects.manage', 'classes.manage', 'subjects.manage', 'admission.view', 'admission.manage', 'rules.manage', 'trash.view', 'trash.restore', 'users.manage', 'planning.view', 'planning.manage_all', 'planning.approve', 'reports.twm_toggle', 'accounts.manage', 'parents.manage'],
        'deputy_upper_secondary' => ['students.add', 'students.edit', 'students.delete', 'students.photo', 'results.save', 'reports.generate', 'students.subject_assign', 'students.subjects.manage', 'classes.manage', 'subjects.manage', 'admission.view', 'admission.manage', 'rules.manage', 'trash.view', 'trash.restore', 'users.manage', 'planning.view', 'planning.manage_all', 'planning.approve', 'reports.twm_toggle', 'accounts.manage', 'parents.manage'],
        'subject_teacher' => ['results.save', 'planning.view', 'planning.manage'],
        'form_teacher' => ['students.add', 'students.edit', 'students.photo', 'results.save', 'attendance.daily.view', 'attendance.daily.manage', 'planning.view', 'planning.manage'],
        'homeroom_teacher' => ['students.add', 'students.edit', 'students.photo', 'results.save', 'homeroom.assign', 'teaching_load.manage', 'homeroom.manage', 'reports.generate', 'attendance.daily.view', 'attendance.daily.manage'],
        'accountant' => ['accounts.manage', 'parents.manage', 'students.add', 'students.edit', 'students.photo'],
    ];

    /** v1 column flags and the v2 permission each one becomes. [V1:permissions.php:23,142-143] */
    public const FLAGS = [
        'can_download' => 'files.download',
        'can_access_sms_center' => 'sms.center',
        'can_view_all_sms_audit' => 'sms.audit.all',
    ];

    /**
     * The effective v1 set: role defaults, stored rows, and the three column flags. No revokes exist in v1.
     *
     * @param  list<string>  $stored
     * @param  array<string, mixed>  $flags
     * @return list<string>
     */
    public static function effective(string $role, array $stored, array $flags): array
    {
        $set = self::ROLE_DEFAULTS[$role] ?? [];
        if ($role === 'form_teacher') {
            $set = array_merge($set, self::ROLE_DEFAULTS['homeroom_teacher']);
        }
        $set = array_merge($set, $stored);
        foreach (self::FLAGS as $column => $perm) {
            if ((int) ($flags[$column] ?? 0) === 1) {
                $set[] = $perm;
            }
        }

        return array_values(array_unique($set));
    }

    /** @return list<string> every permission name v2 knows */
    public static function catalog(): array
    {
        return array_keys(array_merge(...array_values(config('permissions_catalog.modules'))));
    }
}
