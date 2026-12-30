<?php

/*
| Route -> ability map for the deny-by-default sweep (task 2.3). Written by hand from the controllers and Form Requests.
| Every named route must appear here (RouteSweepTest fails otherwise), so a new route forces a human to declare who may use it.
|
| kind:
|   ability  who may use it is derived from the permission fixture: 'any' = holds at least one, 'all' = holds every one,
|            'roles' = an explicit role list (policy rules that are about ownership, not a permission).
|   self     any signed-in, active, verified user (own profile, own session). Never role-gated.
|   public   reachable without signing in.
|   exempt   exercised by its own test, not by the sweep (reason given).
| body: minimal valid payload. '@thing.prop' reads the sweep world, '#version.staff' / '#version.role' read the optimistic version,
|       '#uniq' is a fresh unique string, '#future' is a date next week. confirm: true = the request is made with a fresh password confirmation.
*/

$ability = fn (string $kind, array|string $abilities, array $extra = []) => [
    'kind' => 'ability', $kind => (array) $abilities,
] + $extra;
$any = fn (array|string $a, array $extra = []) => $ability('any', $a, $extra);
$all = fn (array|string $a, array $extra = []) => $ability('all', $a, $extra);
$self = ['kind' => 'self'];
$parentRefused = ['kind' => 'self', 'refused_roles' => ['parent'], 'reason' => 'parent-only accounts are limited to the portal routes (EnsurePortalOnlyUser)'];
$public = ['kind' => 'public'];

return [
    // ── Unnamed routes behind auth that the sweep cannot name (matched by URI) ──
    'unnamed_authenticated_uris' => ['settings'],

    // Routes that answer something other than 403 to a refused role: route => ['denied' => status, 'finding' => text]. None since F4 was fixed.
    'known_divergences' => [],

    'routes' => [
        // public / guest
        'home' => $public, 'login' => $public, 'password.request' => $public, 'password.email' => $public,
        'password.reset' => $public, 'password.store' => $public, 'two-factor.login' => $public,
        'verification.verify' => ['kind' => 'exempt', 'reason' => 'signed URL; covered by Auth/EmailVerificationTest'],

        // self-service (any signed-in user)
        // A parent-only account may use only the routes EnsurePortalOnlyUser allows; the others below refuse the parent role with 403.
        'dashboard' => $self, 'logout' => $self,
        'search.index' => $parentRefused, 'verification.notice' => $parentRefused, 'verification.send' => $parentRefused,
        'password.confirm' => $self, 'password.confirm.store' => $self,
        'appearance' => $self, 'password.edit' => $self, 'password.update' => $self,
        'profile.edit' => $self, 'profile.update' => $self, 'profile.photo.update' => $parentRefused, 'profile.photo.destroy' => $parentRefused,
        'two-factor.index' => $self, 'two-factor.enable' => $self, 'two-factor.disable' => ['kind' => 'self', 'refused_roles' => ['super_admin', 'admin'], 'reason' => 'design �8: 2FA is mandatory for admin and super_admin'], 'two-factor.confirm' => $self,
        'two-factor.qr-code' => $self, 'two-factor.recovery-codes' => $self, 'two-factor.recovery-codes.regenerate' => $self,
        'imports.template.students' => $parentRefused, // header-only CSV, no student data

        // academic years and terms
        'academic-years.index' => $ability('roles', ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']), // admins, and the heads and deputies who open and close their level's terms,
        'academic-years.show' => $ability('roles', ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']),
        'academic-years.store' => $any('academic_years.manage', ['body' => ['year_label' => '#uniq', 'start_date' => '2090-08-01', 'end_date' => '2091-07-31']]),
        'academic-years.update' => $any('academic_years.manage', ['body' => ['year_label' => '#uniq', 'start_date' => '2090-08-01', 'end_date' => '2091-07-31']]),
        'academic-years.set-current' => $any('academic_years.manage'),
        'terms.store' => $any('terms.manage', ['body' => ['name' => 'Term 9', 'sort_order' => 9, 'start_date' => '2090-09-01', 'end_date' => '2090-12-01']]),
        'terms.update' => $any('terms.manage', ['body' => ['name' => 'Term 8', 'sort_order' => 8, 'start_date' => '2090-09-01', 'end_date' => '2090-12-01']]),
        'level-terms.open' => $ability('roles', ['super_admin', 'admin']),
        'level-terms.close' => $any('level_terms.manage'),
        'level-terms.assessment-period' => $ability('roles', ['super_admin', 'admin', 'head_of_primary'], ['body' => ['period' => 'midterm']]),
        'level-terms.switch-current' => $any('level_terms.manage'),
        'level-terms.open-edit-window' => $ability('roles', ['super_admin', 'admin']),
        'level-terms.close-edit-window' => $ability('roles', ['super_admin', 'admin']),

        // sections, year groups, classes, subjects
        'school-setup.index' => $ability('roles', ['super_admin', 'admin']),
        'school-setup.profile' => $ability('roles', ['super_admin', 'admin']),
        'school-setup.profile.update' => $any('reports.templates.manage', ['body' => ['name' => 'School', 'motto' => 'Motto']]),
        'saved-views.store' => $any('students.view', ['body' => ['page' => 'students', 'name' => '#uniq', 'filters' => ['status' => 'active']]]),
        'saved-views.destroy' => ['kind' => 'exempt', 'reason' => 'ability is ownership of the view, not a permission; covered by SavedViewTest'],
        'sections.index' => $ability('roles', ['super_admin', 'admin']), // School Setup is for admins only; heads keep their lists under Academics,
        'sections.edit' => $any('sections.manage'),
        'sections.store' => $any('sections.manage', ['body' => ['code' => 'sweep_new', 'name' => 'Sweep new']]),
        'sections.update' => $any('sections.manage', ['body' => ['name' => 'Renamed']]),
        'sections.destroy' => $any('sections.manage'),
        'year-groups.index' => $ability('roles', ['super_admin', 'admin']),
        'year-groups.create' => $any('year_groups.manage'),
        'year-groups.edit' => $any('year_groups.manage'),
        'year-groups.store' => $any('year_groups.manage', ['body' => ['section_id' => '@section.id', 'name' => '#uniq']]),
        'year-groups.update' => $any('year_groups.manage', ['body' => ['name' => '#uniq']]),
        'year-groups.destroy' => $any('year_groups.manage'),
        'classes.index' => $any('classes.view'),
        'classes.show' => $ability('roles', ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary', 'homeroom_teacher', 'assistant_teacher', 'subject_teacher']), // leaders, and teachers linked to the class (the sweep's teacher is; an unlinked teacher gets 403, see RoleScopedExperienceTest),
        'classes.create' => $any('classes.manage'),
        'classes.edit' => $any('classes.manage'),
        'classes.store' => $any('classes.manage', ['body' => ['year_group_id' => '@yearGroup.id', 'stream' => 'Z']]),
        'classes.update' => $any('classes.manage', ['body' => ['stream' => 'Y']]),
        'classes.destroy' => $any('classes.manage'),
        // reports (R1): groups need the report ability; reports themselves apply scope per class, covered by the scope matrix
        'reports.results' => $any('results.save'),
        'reports.attendance' => $any(['results.save', 'attendance.daily.view']),
        'reports.students' => $any('students.view'),
        'reports.teaching' => $any('classes.view'),
        'reports.exports.index' => $any('files.download'),
        // report branding (4b1): the page needs either permission; the image routes and the upload are checked per image or kind in the action
        // report card preview (4b2): the page needs reports.generate; each card needs the whole class in scope, checked by the policy
        'reports.cards.index' => $any('reports.generate'),
        'reports.cards.store' => ['kind' => 'exempt', 'reason' => 'needs reports.generate plus the pupil whole class in scope, not a role; covered by ReportCardPreviewTest'],
        'reports.cards.pdf' => ['kind' => 'exempt', 'reason' => 'needs reports.generate plus the pupil whole class in scope, not a role; covered by ReportCardPreviewTest'],
        // class runs (4c): the page ability is reports.generate; the class in scope (and the open term) is the policy, covered by ReportCardBatchesTest
        'reports.cards.batches.store' => ['kind' => 'exempt', 'reason' => 'needs reports.generate plus the whole class in scope, not a role; covered by ReportCardBatchesTest'],
        'reports.cards.batches.retry' => ['kind' => 'exempt', 'reason' => 'needs reports.generate plus the batch class in scope; covered by ReportCardBatchesTest'],
        'reports.cards.batches.zip' => ['kind' => 'exempt', 'reason' => 'needs reports.generate plus the batch class in scope and a live zip; covered by ReportCardBatchesTest'],
        'reports.cards.terms.update' => ['kind' => 'exempt', 'reason' => 'admin and super_admin only, with a reason; covered by ReportCardTermTest'],
        // approval (4d): reports.approve plus a leader of the class or section in scope, decided by ReportCardPolicy; covered by ReportCardApprovalTest
        'reports.cards.approve' => ['kind' => 'exempt', 'reason' => 'needs reports.approve plus a leader with the class in scope; covered by ReportCardApprovalTest'],
        'reports.cards.publish' => ['kind' => 'exempt', 'reason' => 'needs reports.approve plus a leader with the class in scope; covered by ReportCardApprovalTest'],
        'reports.cards.unpublish' => ['kind' => 'exempt', 'reason' => 'needs reports.approve plus a leader with the class in scope, and a reason; covered by ReportCardApprovalTest'],
        'reports.cards.withdraw' => ['kind' => 'exempt', 'reason' => 'needs reports.approve plus a leader with the class in scope, and a reason; covered by ReportCardApprovalTest'],
        'parent.report-cards.index' => ['kind' => 'exempt', 'reason' => 'a guardian of the pupils only (ParentReportCards); an account with no linked child sees an empty page; covered by ParentReportCardsTest'],
        'parent.report-cards.pdf' => ['kind' => 'exempt', 'reason' => 'a guardian of the pupil only (ParentReportCards, every miss a 404); covered by ParentReportCardsTest'],
        'portal.home' => ['kind' => 'exempt', 'reason' => 'the family overview: the guardian link of the signed-in user decides (OwnChildren), every miss is a 404; covered by PortalAccessTest'],
        'portal.child' => ['kind' => 'exempt', 'reason' => 'a child overview: the guardian link of the signed-in user decides (OwnChildren), every miss is a 404; covered by PortalAccessTest'],
        'portal.child.reports' => ['kind' => 'exempt', 'reason' => 'a child report cards tab: the guardian link of the signed-in user decides (OwnChildren), every miss is a 404; covered by PortalAccessTest'],
        'portal.child.results' => ['kind' => 'exempt', 'reason' => 'a child results tab: the guardian link of the signed-in user decides (OwnChildren), every miss is a 404; covered by PortalAccessTest'],
        'portal.child.photo' => ['kind' => 'exempt', 'reason' => 'a child photo: the guardian link of the signed-in user decides (OwnChildren), every miss is a 404; covered by PortalAccessTest'],
        'reports.branding.index' => $any(['reports.templates.manage', 'reports.generate']),
        'reports.branding.settings' => $any('reports.templates.manage', ['body' => ['settings' => ['reports_school_name' => 'x', 'reports_primary_head_name' => 'x', 'reports_secondary_head_name' => 'x', 'reports_school_motto' => 'x']]]),
        'reports.branding.assets.store' => ['kind' => 'exempt', 'reason' => 'a multipart upload; the kind decides the permission (branding kinds need reports.templates.manage, a signature needs reports.generate); covered by ReportBrandingTest'],
        'reports.branding.assets.show' => ['kind' => 'exempt', 'reason' => 'ability depends on the image (own signature or reports.templates.manage); covered by ReportBrandingTest'],
        'reports.branding.assets.destroy' => ['kind' => 'exempt', 'reason' => 'ability depends on the image (own signature or reports.templates.manage); covered by ReportBrandingTest'],
        'reports.show' => ['kind' => 'exempt', 'reason' => 'ability and scope depend on the report and class, not a role; covered by ReportScopeMatrixTest and ReportEngineTest'],
        'reports.exports.store' => ['kind' => 'exempt', 'reason' => 'needs files.download plus the report ability and scope; covered by ReportExportsTest'],
        'reports.exports.download' => ['kind' => 'exempt', 'reason' => 'signed URL plus owner and files.download; covered by ReportExportsTest'],
        'reports.exports.destroy' => ['kind' => 'exempt', 'reason' => 'owner plus files.download; covered by ReportExportsTest'],
        'attendance.dashboard.index' => $any('attendance.daily.view'),
        'attendance.students.history' => ['kind' => 'exempt', 'reason' => 'needs attendance.daily.view AND a class the student is on, not a role; covered by StudentHistoryTest'],
        'attendance.register.index' => $any('attendance.daily.view'),
        'attendance.register.store' => ['kind' => 'exempt', 'reason' => 'admin or class staff of that class, not a role; covered by AttendanceAccessMatrixTest and SaveRegisterTest'],
        'attendance.register.clear' => ['kind' => 'exempt', 'reason' => 'same ownership rules as saving, today only; covered by ClearRegisterTest'],
        'attendance.trash.restore' => ['kind' => 'exempt', 'reason' => 'needs trash.restore AND the right to record that class, not a role; covered by AttendanceTrashTest'],
        'attendance.term-totals.index' => $any('attendance.daily.view'),
        'attendance.term-totals.sync' => ['kind' => 'exempt', 'reason' => 'same right as recording that class (class staff, head, deputy, admin), not a role; covered by TermTotalsEditAccessTest'],
        'attendance.term-totals.sync-section' => ['kind' => 'exempt', 'reason' => 'needs the right to record every class of the section; covered by TermTotalsEditAccessTest'],
        'attendance.term-totals.update' => ['kind' => 'exempt', 'reason' => 'same right as recording that class plus a reason; covered by TermTotalsTest and TermTotalsEditAccessTest'],
        'attendance.closures.index' => $any('attendance.daily.view'),
        'attendance.closures.store' => ['kind' => 'exempt', 'reason' => 'admin and super_admin only, not a permission list; covered by SchoolClosureTest'],
        'attendance.closures.destroy' => ['kind' => 'exempt', 'reason' => 'admin and super_admin only; covered by SchoolClosureTest'],
        'assessment.absences.index' => $any('results.save'),
        'assessment.cpa.index' => $any('results.save'),
        'assessment.class-comments.index' => $any('results.save'),
        'assessment.subject-comments.index' => $any('results.save'),
        'assessment.class-comments.store' => ['kind' => 'exempt', 'reason' => 'homeroom, assistant and level leaders by class (MarkAccess), not a role; covered by CommentAccessTest and CommentScreensTest'],
        'assessment.subject-comments.store' => ['kind' => 'exempt', 'reason' => 'the same ownership as that subject marks, not a role; covered by CommentAccessTest and CommentScreensTest'],
        'assessment.class-comments.suggest' => ['kind' => 'exempt', 'reason' => 'the same ownership as writing the class comment, re-checked in the action; covered by SuggestCommentsTest'],
        'assessment.subject-comments.suggest' => ['kind' => 'exempt', 'reason' => 'the same ownership as writing the subject comment, re-checked in the action; covered by SuggestCommentsTest'],
        'assessment.comment-rules.index' => $any('rules.manage'),
        'assessment.comment-rules.store' => ['kind' => 'exempt', 'reason' => 'rules.manage inside the user own sections, checked in the action; covered by CommentRuleScreenTest'],
        'assessment.comment-rules.update' => ['kind' => 'exempt', 'reason' => 'rules.manage inside the user own sections, checked in the action; covered by CommentRuleScreenTest'],
        'assessment.cpa.store' => ['kind' => 'exempt', 'reason' => 'ownership rules (class, CPA subject, window), not a role; covered by CpaRatingsTest'],
        'assessment.cpa.clear' => ['kind' => 'exempt', 'reason' => 'same ownership rules as saving; covered by CpaRatingsTest'],
        'assessment.skills.index' => $any('results.save'),
        'assessment.skills.store' => ['kind' => 'exempt', 'reason' => 'ownership rules (class staff or primary leader, window), not a role; covered by SkillRatingsTest'],
        'assessment.skills.clear' => ['kind' => 'exempt', 'reason' => 'same ownership rules as saving; covered by SkillRatingsTest'],
        'assessment.marks.index' => $any('results.save'),
        'assessment.marks.store' => ['kind' => 'exempt', 'reason' => 'ownership rules (class, subject, window), not a role; covered by SaveMarksTest and MarkAccessTest'],
        'assessment.marks.absence' => ['kind' => 'exempt', 'reason' => 'primary homeroom, assistant and leaders by class, not a role; covered by AbsenceTest and PrimaryAccessTest'],
        'assessment.marks.clear' => ['kind' => 'exempt', 'reason' => 'same ownership rules as saving; covered by ClearMarksTest'],
        'assessment.releases.index' => $ability('roles', ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']),
        'assessment.corrections.index' => $ability('roles', ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']),
        'assessment.corrections.store' => ['kind' => 'exempt', 'reason' => 'named roles by section scope plus results.save, re-checked in the action; covered by CorrectionAccessTest'],
        'assessment.releases.store' => ['kind' => 'exempt', 'reason' => 'named roles by section scope, not a permission; covered by ReleaseAccessTest'],
        'assessment.releases.retry' => ['kind' => 'exempt', 'reason' => 'same section rule as release; covered by ReleaseAccessTest and FreezeJobTest'],
        'assessment.releases.withdraw' => ['kind' => 'exempt', 'reason' => 'same section rule as release, with a reason; covered by ReleaseAccessTest and WithdrawReleaseTest'],
        'assessment.schemes.index' => $any('settings.manage'),
        'assessment.schemes.create' => $any('settings.manage'),
        'assessment.schemes.store' => $any('settings.manage'),
        'assessment.schemes.versions.create' => $any('settings.manage'),
        'assessment.schemes.versions.store' => $any('settings.manage'),
        'assessment.grade-scales.index' => $any('settings.manage'),
        'assessment.grade-scales.create' => $any('settings.manage'),
        'assessment.grade-scales.store' => $any('settings.manage'),
        'assessment.rating-scales.index' => $any('settings.manage'),
        'assessment.rating-scales.create' => $any('settings.manage'),
        'assessment.rating-scales.store' => $any('settings.manage'),
        'assessment.term-schemes.index' => $any('settings.manage'),
        'assessment.term-schemes.store' => $any('settings.manage'),
        'assessment.term-schemes.defaults.store' => $any('settings.manage'),
        'subjects.index' => $any('subjects.manage'),
        'subjects.create' => $any('subjects.manage'),
        'subjects.edit' => $any('subjects.manage'),
        'subjects.store' => $any('subjects.manage', ['body' => ['section_id' => '@section.id', 'name' => '#uniq']]),
        'subjects.update' => $any('subjects.manage', ['body' => ['name' => '#uniq']]),
        'subjects.deactivate' => $any('subjects.manage'),

        // class staff, teaching load, student subjects
        'class-staff.index' => $any('homeroom.manage'),
        'class-staff.show' => $any('homeroom.manage'),
        'class-staff.store' => $any('homeroom.assign', ['body' => ['user_id' => '@teacher.id', 'role' => 'assistant']]),
        'class-staff.destroy' => $any('homeroom.assign'),
        'teacher-assignments.index' => $any('teaching_load.manage'),
        'teacher-assignments.show' => $any('teaching_load.manage'),
        'teacher-assignments.store' => $any('teaching_load.manage', ['body' => ['user_id' => '@homeroom.id', 'subject_id' => '@subject.id', 'academic_year_id' => '@academicYear.id']]),
        'teacher-assignments.destroy' => $any('teaching_load.manage'),
        'student-subjects.index' => $any('students.subjects.manage'),
        'student-subjects.show' => $any('students.subjects.manage'),
        'student-subjects.store' => $any('students.subject_assign', ['body' => ['student_id' => '@student.id', 'subject_id' => '@subject.id', 'academic_year_id' => '@academicYear.id']]),
        'student-subjects.destroy' => $any('students.subject_assign'),

        // students, leave, guardians
        'students.index' => $any('students.view'),
        'students.show' => $any('students.view'),
        'students.photo' => $any('students.view'),
        'students.create' => $any('students.add'),
        'students.store' => $any('students.add', ['body' => ['admission_number' => '#uniq', 'first_name' => 'A', 'last_name' => 'B', 'date_of_birth' => '2015-01-01', 'gender' => 'M', 'nationality' => 'Kenyan', 'class_id' => '@schoolClass.id']]),
        'students.edit' => $any('students.edit'),
        'students.update' => $any('students.edit', ['body' => ['admission_number' => '#uniq', 'first_name' => 'A', 'last_name' => 'B', 'date_of_birth' => '2015-01-01', 'gender' => 'M', 'nationality' => 'Kenyan']]),
        'students.move' => $any('students.edit', ['body' => ['class_id' => '@schoolClass.id']]),
        'students.photo.update' => $any('students.photo'),
        'students.photo.destroy' => $any('students.photo'),
        'students.leave-requests.index' => $any('students.leave.approve'),
        'students.leave-requests.store' => $any('students.leave.request', ['body' => ['leave_date' => '#future', 'reason' => 'Family event']]),
        'leave-requests.approve' => $any('students.leave.approve', ['body' => ['review_note' => 'ok']]),
        'leave-requests.reject' => $any('students.leave.approve', ['body' => ['review_note' => 'no']]),
        'students.guardians.search' => $all(['students.view', 'guardians.view']),
        'students.guardians.link' => $any('guardians.manage', ['body' => ['guardian_id' => '@guardian.id', 'relation' => 'Aunt']]),
        'students.guardians.unlink' => $any('guardians.manage'),
        'guardians.store' => $any('guardians.manage', ['body' => ['full_name' => 'Pat Doe', 'preferred_channel' => 'sms', 'student_id' => '@student.id', 'relation' => 'Aunt']]),
        'guardians.edit' => $any('guardians.manage'),
        'guardians.update' => $any('guardians.manage', ['body' => ['full_name' => 'Pat Doe', 'preferred_channel' => 'sms']]),
        // Portal access (7a-1): both rights are needed, link-to-staff is admin only. Guest activation routes are public.
        'portal-access.index' => $any('parents.manage'),
        'guardians.portal-invites.store' => $all(['guardians.manage', 'parents.manage'], ['body' => ['channel' => 'code']]),
        'guardians.portal-invites.destroy' => $all(['guardians.manage', 'parents.manage']),
        'guardians.portal-link-staff' => $ability('roles', ['super_admin', 'admin']),
        'portal.activate' => $public, 'portal.activate.link' => $public, 'portal.activate.store' => $public,

        // Planning (8a-1): the list needs planning.view; every scheme route is scoped by class and subject, not a role (PlanningAccess)
        'planning.index' => $any('planning.view'),
        'planning.schemes.show' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (view), not a role; covered by Planning/SchemeAccessTest'],
        'planning.schemes.setup' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (write), not a role; covered by Planning/SchemeAccessTest'],
        'planning.schemes.submit' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (write), not a role; covered by Planning/SchemeAccessTest'],
        'planning.schemes.approve' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (decide), not a role; covered by Planning/SchemeAccessTest'],
        'planning.schemes.reject' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (decide), not a role; covered by Planning/SchemeAccessTest'],
        'planning.schemes.copy' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (write), not a role; covered by Planning/SchemeAccessTest'],
        'planning.rows.update' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (write), not a role; covered by Planning/SchemeAccessTest'],
        'planning.rows.reopen' => ['kind' => 'exempt', 'reason' => 'class, subject and section scope (decide), not a role; covered by Planning/SchemeAccessTest'],

        // imports: view/cancel are owner-or-admin on someone else's import; commit is uploader-only
        'imports.students.create' => $all(['students.add', 'guardians.manage']),
        'imports.students.store' => $all(['students.add', 'guardians.manage']),
        'imports.staff.create' => $any('staff.manage'),
        'imports.staff.store' => $any('staff.manage'),
        'imports.teaching-load.create' => $any('teaching_load.manage'),
        'imports.teaching-load.store' => $any('teaching_load.manage'),
        'imports.show' => ['kind' => 'ability', 'roles' => ['super_admin', 'admin']],
        'imports.status' => ['kind' => 'ability', 'roles' => ['super_admin', 'admin']],
        'imports.result' => ['kind' => 'ability', 'roles' => ['super_admin', 'admin']],
        'imports.export-errors' => ['kind' => 'ability', 'roles' => ['super_admin', 'admin']],
        'imports.cancel' => ['kind' => 'ability', 'roles' => ['super_admin', 'admin']],
        'imports.commit' => ['kind' => 'ability', 'roles' => []],

        // staff and access
        'staff.index' => $any(['staff.view', 'staff.roles.assign_limited']),
        'staff.show' => $any(['staff.view', 'staff.roles.assign_limited']),
        'staff.photo' => $any('staff.view'),
        'staff.create' => $any('staff.manage'),
        'staff.store' => $any('staff.manage', ['body' => ['email' => '#uniq@example.test', 'role' => 'subject_teacher', 'section_ids' => ['@section.id']]]),
        'staff.edit' => $any('staff.manage'),
        'staff.update' => $any('staff.manage', ['body' => ['name' => 'Renamed Teacher']]),
        'staff.deactivate' => $any('staff.manage'),
        'staff.reactivate' => $any('staff.manage'),
        'staff.resend-set-password' => $any('staff.manage'),
        'staff.photo.update' => $any('staff.manage'),
        'staff.photo.destroy' => $any('staff.manage'),
        'identity.user-roles.assign' => $any('staff.roles.assign_limited', ['body' => ['role' => 'subject_teacher', 'reason' => 'Sweep check reason', 'version' => '#version.staff']]),
        'identity.user-roles.remove' => $any('staff.roles.assign_limited', ['body' => ['reason' => 'Sweep check reason', 'version' => '#version.staff']]),
        'identity.user-permissions.grant' => $any('permissions.user.manage', ['body' => ['permission' => 'planning.view', 'version' => '#version.staff']]),
        'identity.user-permissions.revoke' => $any('permissions.user.manage', ['confirm' => true, 'body' => ['permission' => 'planning.view', 'reason' => 'Sweep check reason', 'version' => '#version.staff']]),
        'identity.user-permissions.reset' => $any('permissions.user.manage', ['confirm' => true, 'body' => ['reason' => 'Sweep check reason', 'version' => '#version.staff']]),
        'identity.role-permissions.index' => $any('roles.manage'),
        'identity.role-permissions.update' => $any('roles.manage', ['confirm' => true, 'body' => ['permissions' => ['planning.view'], 'reason' => 'Sweep check reason', 'version' => '#version.role']]),
    ],
];
