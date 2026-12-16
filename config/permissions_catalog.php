<?php

return [
    // Only super_admin may grant these (password + reason). trash.purge and sms.manage
    // are never granted to anyone but super_admin, whoever grants.
    // A direct grant of any of these makes the holder set up 2FA, like an admin.
    'two_factor_when_granted' => ['permissions.user.manage', 'roles.manage', 'staff.manage', 'staff.roles.assign_limited'],

    'pinned' => ['trash.purge', 'sms.manage', 'roles.manage', 'permissions.user.manage'],

    // admin may grant these, with password confirmation and a reason.
    'sensitive' => [
        // finance
        'accounts.manage', 'parents.manage',
        // sms
        'sms.send', 'sms.center', 'sms.audit.all',
        // exam printing
        'examinations.review', 'examinations.print', 'examinations.edit_copies',
        // school-wide operations and data export
        'users.edit_others', 'sections.manage', 'rollover.manage', 'stream_transfer.manage', 'files.download',
        // permissions that confer power over other accounts
        'staff.manage', 'staff.roles.assign_limited',
        // approving a leave request closes the student's enrolment and marks them left
        'students.leave.approve',
    ],

    // The only roles a section leader may assign or remove.
    'limited_assignable_roles' => ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'],

    // Never a role default on any role except admin (design §5).
    'admin_floor' => ['deputy.all_classes', 'files.download', 'sms.center', 'sms.audit.all'],

    // Grouping and labels for the permission screens. Every seeded permission appears once.
    'modules' => [
        'Students' => [
            'students.view' => 'View students',
            'students.add' => 'Add students',
            'students.edit' => 'Edit students',
            'students.delete' => 'Delete students',
            'students.photo' => 'Manage student photos',
            'students.subjects.manage' => 'Manage student subject choices',
            'students.subject_assign' => 'Assign subjects to students',
            'students.leave.request' => 'Request student leave',
            'students.leave.approve' => 'Approve student leave',
            'manage_student_sis_data' => 'Manage student information records',
            'guardians.view' => 'View guardians',
            'guardians.manage' => 'Manage guardians',
        ],
        'Results and reports' => [
            'results.save' => 'Enter and edit marks',
            'result_entry_sub_windows' => 'Manage result entry windows',
            'reports.generate' => 'Generate report cards',
            'reports.twm_toggle' => 'Toggle TWM evidence on report cards',
            'rules.manage' => 'Manage comment rules',
        ],
        'Academics' => [
            'classes.view' => 'View classes',
            'classes.manage' => 'Manage classes',
            'year_groups.view' => 'View year groups',
            'year_groups.manage' => 'Manage year groups',
            'subjects.manage' => 'Manage subjects',
            'subjects.assign' => 'Set subject teaching assignments',
            'homeroom.assign' => 'Assign homeroom teachers',
            'homeroom.manage' => 'Manage homeroom teachers',
            'teaching_load.manage' => 'Manage teaching load',
            'deputy.all_classes' => 'Deputy access to all classes',
        ],
        'School setup' => [
            'sections.view' => 'View sections',
            'sections.manage' => 'Manage sections',
            'academic_years.view' => 'View academic years',
            'academic_years.manage' => 'Manage academic years',
            'terms.view' => 'View terms',
            'terms.manage' => 'Manage terms',
            'level_terms.view' => 'View level terms',
            'level_terms.manage' => 'Manage level terms',
            'settings.manage' => 'Manage school settings',
            'branding.manage' => 'Manage branding',
            'stream_transfer.manage' => 'Transfer students between streams',
            'rollover.manage' => 'Run academic year rollover',
        ],
        'Admissions' => [
            'admission.view' => 'View admissions',
            'admission.manage' => 'Manage admission records',
            'admission.review' => 'Approve and reject admissions',
        ],
        'Attendance' => [
            'attendance.daily.view' => 'View daily attendance',
            'attendance.daily.manage' => 'Record daily attendance',
        ],
        'Planning' => [
            'planning.view' => 'View schemes and lesson plans',
            'planning.manage' => 'Edit own schemes and lesson plans',
            'planning.manage_all' => 'Edit plans across the teaching band',
            'planning.approve' => 'Approve schemes and lesson plans',
        ],
        'Examinations' => [
            'examinations.submit' => 'Submit exam papers',
            'examinations.review' => 'Review exam papers',
            'examinations.print' => 'Print exam papers',
            'examinations.edit_copies' => 'Edit print copy numbers',
        ],
        'Finance' => [
            'accounts.manage' => 'Manage fees and invoices',
            'parents.manage' => 'Manage parent portal accounts',
        ],
        'Messaging' => [
            'sms.send' => 'Send SMS',
            'sms.center' => 'Use the SMS centre',
            'sms.audit.all' => 'View all SMS logs',
            'sms.manage' => 'Configure the SMS gateway',
        ],
        'Files and trash' => [
            'files.download' => 'Export and download files',
            'trash.view' => 'View the trash',
            'trash.restore' => 'Restore from the trash',
            'trash.purge' => 'Permanently purge the trash',
        ],
        'Staff and access' => [
            'staff.view' => 'View staff',
            'staff.manage' => 'Manage staff',
            'users.manage' => 'Manage users',
            'users.edit_others' => 'Edit other staff accounts',
            'management.assign_users' => 'Assign staff to roles and classes',
            'staff.roles.assign_limited' => 'Assign teaching roles in own sections',
            'roles.manage' => 'Change role permissions',
            'permissions.user.manage' => 'Grant and revoke per-person permissions',
        ],
    ],
];
