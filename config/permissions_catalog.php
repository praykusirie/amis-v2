<?php

return [
    // Only super_admin may grant these (password + reason). trash.purge and sms.manage
    // are never granted to anyone but super_admin, whoever grants.
    // A direct grant of any of these makes the holder set up 2FA, like an admin.
    'two_factor_when_granted' => ['permissions.user.manage', 'roles.manage', 'staff.manage', 'staff.roles.assign_limited', 'staff.permissions.grant_below', 'staff.sections.assign_below'],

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
        'staff.manage', 'staff.roles.assign_limited', 'staff.permissions.grant_below', 'staff.sections.assign_below',
        // approving a withdrawal request closes the student's enrolment and marks them left
        'students.leave.approve',
        // controls grading schemes and scales
        'settings.manage',
    ],

    // Roles that carry the "managers may assign" flag by default (heads and deputies may hand them out and take them away).
    // A role's flag lives in `role_settings`; an admin changes it. This list only seeds the built-in roles.
    'limited_assignable_roles' => ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'],

    // The manager ladder: a person may manage only people, and give only roles, of a LOWER rank than their own.
    // Built-in roles only; a custom role is Staff (10) or Leader (30), never above a deputy. Rank is about who may manage whom,
    // never about which classes or students anyone sees (that stays with sections and permissions).
    'ladder' => [
        'super_admin' => 100,
        'admin' => 90,
        'head_of_primary' => 70,
        'head_of_secondary' => 70,
        'deputy_lower_secondary' => 50,
        'deputy_upper_secondary' => 50,
        'parent' => 0,
    ],
    'ladder_default_rank' => 10,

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
            'students.leave.request' => 'Request student withdrawal',
            'students.leave.approve' => 'Approve student withdrawal',
            'manage_student_sis_data' => 'Manage student information records',
            'guardians.view' => 'View guardians',
            'guardians.manage' => 'Manage guardians',
        ],
        'Results and reports' => [
            'results.save' => 'Enter and edit marks',
            'result_entry_sub_windows' => 'Manage result entry windows',
            'reports.generate' => 'Generate report cards',
            'reports.approve' => 'Approve and publish report cards',
            'reports.twm_toggle' => 'Toggle TWM evidence on report cards',
            'reports.templates.manage' => 'Manage report card branding and settings',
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
            'examinations.windows.manage' => 'Manage exam submission windows',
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
            'staff.permissions.grant_below' => 'Give extra permissions to staff below you',
            'staff.sections.assign_below' => 'Change the sections of staff below you',
            'roles.manage' => 'Change role permissions',
            'permissions.user.manage' => 'Grant and revoke per-person permissions',
        ],
    ],

    // One plain-language line per permission, shown on the permission screens. Keyed by permission key.
    // Keep each under 120 characters and describe only what the permission really allows.
    'descriptions' => [
        'students.view' => 'See student profiles and class lists.',
        'students.add' => 'Admit a new student and create their record.',
        'students.edit' => 'Change a student\'s details.',
        'students.delete' => 'Remove a student record.',
        'students.photo' => 'Upload or replace a student\'s photo.',
        'students.subjects.manage' => 'Change which subjects a student takes.',
        'students.subject_assign' => 'Assign subjects to students.',
        'students.leave.request' => 'Ask for a student to be withdrawn from the school.',
        'students.leave.approve' => 'Approve or reject withdrawal requests. Approving closes the student\'s class place.',
        'manage_student_sis_data' => 'Edit the extra student information records kept alongside the main profile.',
        'guardians.view' => 'See guardian and parent contact details.',
        'guardians.manage' => 'Add, edit and link guardians to students.',
        'results.save' => 'Enter and change marks while a result window is open.',
        'result_entry_sub_windows' => 'Open and close the windows in which marks can be entered.',
        'reports.generate' => 'Create report cards for students.',
        'reports.approve' => 'Approve, publish, unpublish and unlock the report cards of a class or section you lead. Nothing is sent by this.',
        'reports.twm_toggle' => 'Turn TWM evidence on or off on report cards.',
        'reports.templates.manage' => 'Upload the school logos, stamp and head signatures for report cards and set the head names and motto.',
        'rules.manage' => 'Create and edit the rules that choose report comments.',
        'classes.view' => 'See classes and who is in them.',
        'classes.manage' => 'Create and edit classes.',
        'year_groups.view' => 'See year groups.',
        'year_groups.manage' => 'Create and edit year groups.',
        'subjects.manage' => 'Create, edit and deactivate subjects.',
        'subjects.assign' => 'Decide which teacher teaches which subject in a class.',
        'homeroom.assign' => 'Choose the homeroom teacher for a class.',
        'homeroom.manage' => 'Manage homeroom teacher assignments across classes.',
        'teaching_load.manage' => 'Set and adjust how much each teacher teaches.',
        'deputy.all_classes' => 'Act as deputy in every class, not only the ones assigned.',
        'sections.view' => 'See school sections such as Primary and IGCSE.',
        'sections.manage' => 'Create and change school sections.',
        'academic_years.view' => 'See academic years.',
        'academic_years.manage' => 'Create academic years and set the current one.',
        'terms.view' => 'See terms.',
        'terms.manage' => 'Create, open and close terms.',
        'level_terms.view' => 'See the term each level is currently in.',
        'level_terms.manage' => 'Set the current term for each level.',
        'settings.manage' => 'Change school-wide settings.',
        'branding.manage' => 'Change the school logo and branding.',
        'stream_transfer.manage' => 'Move students from one stream to another.',
        'rollover.manage' => 'Run the end-of-year rollover into the next academic year.',
        'admission.view' => 'See admission applications and their status.',
        'admission.manage' => 'Create and edit admission records.',
        'admission.review' => 'Approve or reject admissions.',
        'attendance.daily.view' => 'See daily attendance records.',
        'attendance.daily.manage' => 'Record and correct daily attendance.',
        'planning.view' => 'Read schemes of work and lesson plans.',
        'planning.manage' => 'Write and edit your own schemes of work and lesson plans.',
        'planning.manage_all' => 'Edit schemes and lesson plans written by other teachers in the band.',
        'planning.approve' => 'Approve or return schemes of work and lesson plans.',
        'examinations.submit' => 'Upload exam papers for review.',
        'examinations.review' => 'Review uploaded exam papers and approve or reject them.',
        'examinations.print' => 'Print approved exam papers.',
        'examinations.edit_copies' => 'Change how many copies of an exam paper are printed.',
        'examinations.windows.manage' => 'Open, edit and close exam submission windows for your own sections.',
        'accounts.manage' => 'Manage fees and invoices.',
        'parents.manage' => 'Manage parent portal accounts.',
        'sms.send' => 'Send SMS messages to parents and staff.',
        'sms.center' => 'Open the SMS centre.',
        'sms.audit.all' => 'See the SMS log for the whole school.',
        'sms.manage' => 'Set up the SMS gateway connection.',
        'files.download' => 'Export and download files from the system.',
        'trash.view' => 'See records that were moved to the trash.',
        'trash.restore' => 'Bring a record back from the trash.',
        'trash.purge' => 'Delete trashed records for good. This cannot be undone.',
        'staff.view' => 'See staff profiles.',
        'staff.manage' => 'Add, edit and deactivate staff accounts.',
        'users.manage' => 'Manage user accounts.',
        'users.edit_others' => 'Edit other staff members\' accounts.',
        'management.assign_users' => 'Assign staff to roles and classes.',
        'staff.roles.assign_limited' => 'Give teaching roles to staff in your own sections.',
        'staff.permissions.grant_below' => 'Give or take away extra permissions for staff below you in your own sections, only permissions you hold yourself.',
        'staff.sections.assign_below' => 'Give or take away sections for staff below you, only sections you look after yourself.',
        'roles.manage' => 'Change which permissions each role has.',
        'permissions.user.manage' => 'Give or take away permissions for one person.',
    ],
];
