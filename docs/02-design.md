# AMIS v2 – System Design

Status: DRAFT for approval. Live, editable version: https://claude.ai/artifact/9MkHtQzCSgjf3zeJ722grH
Requirements are in 01-prd.md; this file says HOW.

## 1. Decisions
| Topic | Decision |
|---|---|
| Backend | Laravel 12, PHP 8.4 on server (8.3+ local) |
| Frontend | Inertia + React + TypeScript + shadcn/ui + Tailwind, built locally/CI (no Node on server) |
| Auth | Starter-kit auth / Fortify sessions: login, reset, email verification, 2FA (mandatory for admin and super_admin, optional for others); spatie/laravel-permission for roles |
| Hosting | Existing cPanel host (PHP 8.4.28, MariaDB 10.11.20) |
| Database | MariaDB 10.11 everywhere (local too) |

## 2. Architecture
Modular monolith. Modules under `app/Modules/`:
Core (sections, classes, years, terms, students, staff) · Identity (users, roles, guardians) ·
Assessment (schemes, marks, ratings, comments) · Reporting (report cards, dispatch) · Attendance ·
Admissions & SIS · Planning (schemes of work, lesson plans, homework) · Examinations (windows,
submissions, printing) · Finance (fees, invoices, payments) · Messaging (email, SMS, WhatsApp) ·
Admin (settings, branding, audit, recycle bin, rollover).

Each module owns its models, policies, controllers, Form Requests, Actions, Jobs, Inertia pages
(`resources/js/pages/<module>/`) and tests. Modules talk through Action classes and events
(e.g. `ReportCardPublished` → Messaging sends notices).

**Module convention** (established task 1.1)
- **Autoload**: `"App\\": "app/"` already covers `App\Modules\<Module>\...`. No composer.json change needed.
- **Service provider**: each module has `app/Modules/<Module>/<Module>ServiceProvider.php`, registered in
  `bootstrap/providers.php`. It calls `loadRoutesFrom(__DIR__.'/routes.php')` and registers the module policy
  with `Gate::policy(Model::class, Policy::class)`.
- **Routes**: `app/Modules/<Module>/routes.php`, wrapped in `Route::middleware(['web', 'auth', 'verified'])`.
  Explicit `web` is required: routes loaded outside `routes/web.php` don't inherit the web middleware group.
- **Migrations**: `database/migrations/` standard. No `loadMigrationsFrom` or phpstan config changes needed.
- **Factories**: `app/Modules/<Module>/Factories/` with namespace `App\Modules\<Module>\Factories\`.
  Each model overrides `newFactory()`. Larastan annotation: `/** @use HasFactory<ModelFactory> */`.
- **Seeders**: `database/seeders/` standard.
- **Permissions** (task 2.1 shipped): spatie/laravel-permission with `register_permission_check_method = false`.
  One `Gate::before` in `IdentityServiceProvider`: super_admin bypass → revoke check (`user_permission_revokes`)
  → `checkPermissionTo` fallback. Policy methods call `$user->can('module.ability')` as before.
  Tests grant permissions with `Permission::firstOrCreate` + `givePermissionTo`; never `Gate::define`.
- **Section codes** (task 1.2 seeds): `early_years`, `primary`, `lower_secondary`, `igcse`, `a_level`.

**v1 mapping notes** (reference for tasks 1.2 and Phase 13)
- v1 `academic_stages.stage_key` and `stage_name` become `sections.code` and `sections.name`.
- v1 `classes` hang directly off a `stage_id`; task 1.2 adds `year_groups` in between.
- v1 `classes.homeroom_teacher_id` moves to `class_staff` (role: homeroom/assistant).
- v1 term lifecycle columns (`status`, `results_released`, `is_locked`, `unlock_until`, `allow_edit`) and
  `academic_years.is_current` must be included in task 1.2's terms and academic-years migrations.
- Phase 13 import needs a legacy-id mapping table (e.g. `legacy_id_maps`) to link imported v1 rows to
  their new IDs without storing raw v1 IDs in domain columns.

**Open items**
- Email verification is not enforced because `User` lacks `MustVerifyEmail`. Do not change here; a later
  task decides OTP vs password-only parent login (PRD §7.5).
- Phase 13 import must normalise v1 class names (e.g. "Year 8 C", "Year 12") to match the
  sections/year-groups structure.

**cPanel constraints**
- Queue: `database` driver. cPanel cron every minute: `php artisan schedule:run`; scheduler runs
  `queue:work --stop-when-empty --max-time=50`.
- Cache and sessions: `database` driver.
- Files: `storage/app/private`, served through authorized controllers or signed, expiring URLs.
- PDFs: Dompdf in queued jobs; class batches zipped.
- Email: SMTP/Resend; SMS: RodSMS through a queued job with idempotency keys.

## 3. Data model
Start from the v1 schema (docs/legacy/v1_schema_structure_only.sql: 72 tables, 93 FKs) and remove duplication:
- `students` + `tbl_students` → one `students` table, SIS details in related tables.
- `student_subjects` + `student_subject_assignments` → one `student_subjects` (assigned_by, assigned_at).
- Text `academic_year`/`term` columns → `academic_year_id`/`term_id` foreign keys only.
- `classes.homeroom_teacher_id` + `homeroom_assignments` → one `class_staff` (role: homeroom/assistant).
- `test_mark_batches`/`test_mark_rows` are test data → not migrated.
- `parent_accounts` → `users` with role `parent` (same login, reset, 2FA, audit as staff).

Core tables:
- Structure: `sections` → `year_groups` → `classes`; `academic_years` → `terms` (locked, results_released, edit windows).
- People: `users`, `staff_profiles`, `students`, `guardians` (user_id, student_id, relation, is_primary, is_fee_payer), `student_enrollments` (student × class × year).
- Teaching: `subjects` (per section), `teacher_assignments` (teacher × class × subject × year), `class_staff`, `student_subjects`.
- Assessment (built): `assessment_schemes` → `scheme_versions` (→ `scheme_components`, `scheme_report_subjects`),
  `grade_scales`/`grade_scale_bands`, `rating_scales`/`rating_scale_options`, `level_term_schemes` (term × year group × entry kind).
  Entry is open in the current open term of a level, or in a timed edit window (`EntryWindow`); primary also has a per-term assessment period.
  Versions and scales are never updated or deleted; a change is a new version. A link locks on the first mark.
- Assessment results (built): `numeric_scores` (one row per cell, with a version), `result_snapshots` (frozen, immutable).
  `CalculationService` is the only read path: snapshot first, otherwise `ResultCalculator` over the score rows.
- Early Years skill ratings (built, 3.5c): `scheme_skill_categories` and `scheme_skill_competencies` belong to a scheme version (the track is the scheme, Skill-3 or Skill-4, so one name in both tracks is two rows; `legacy_name` is the import key, `report_label` the printed text, `sort` the sheet order the printed report places its ticks by). `skill_ratings` is one row per student, competency and level term, with no class on it, so a child who moves keeps the rating. Ratings from another scheme version stay and are counted, not shown. Competencies are seeded from `database/seeders/data/skill_competencies.csv` (names only).
- Release (built, 3.8a): `result_releases` is one row per level term and section (unique), with `status` (`freezing`, `released`, `failed`), `released_by/at`, progress counts for the freeze job (3.8b), and `withdrawn_at/by/reason`. **What each flag means.** A section's results are visible to parents only when its row has `status = released` AND `withdrawn_at` is empty (`ResultRelease::visible()`); nothing else grants parent visibility. `level_terms.results_released` is kept and means "at least one section of this level term is released and not withdrawn" (set by the release action, recomputed by the withdraw action): it drives the closed-term lock for attendance (`TermGate`) and the pill on the academic-year page, never parent visibility. The v1 term import can set it without any section row; nothing reads it as permission to show results. Release needs a closed term and has no completeness gate (missing marks are shown as counts only). Who: admin and super_admin for every section; heads for their own sections; deputies for their band (all secondary with `deputy.all_classes`); each needs `level_terms.manage` and one of those named roles (`ResultReleasePolicy`), so a direct grant to a teacher reaches nothing. Withdrawing needs the same right and a reason of 10+ characters, hides the results from parents and never deletes a snapshot; releasing again reuses the row. Audit rows (`results.released`, `results.withdrawn`) hold ids and counts only. Reports read a section's results from snapshots only once a row exists for it, withdrawn or not (`ResultsDataset`), so staff never see a recompute of a frozen result. `ReleaseHold::heldStudentIds()` is the Phase 10 fee-hold hook (returns nobody today) and hides a child from parents only.
- Ratings and comments after release (3.8a): they are not snapshotted in 3.8. `ReleaseGuard` makes CPA, skill-rating and comment entry (save and clear) refuse a (level term, section) whose release is `freezing` or `released` and not withdrawn, even inside an edit window (423, "results are released"). `CommentFreeze` is untouched. Phase 4 will freeze ratings and comments with the report card (the card stores what it read and a `data_hash`), after which this guard can go.
- Freeze job (built, 3.8b): releasing a section with unfrozen results creates its row as `freezing` and queues `FreezeSectionResultsJob`. The job works through pupils by id in chunks of 50 (each chunk in one transaction that locks the release row), stops after a 25 s budget and queues itself again from its cursor, so it stays under the 50 s cPanel limit and can be killed at any point and resumed (a rerun finds the finished pairs frozen and writes nothing). The only snapshot writer is `WriteSnapshotsAction` (bulk `insertOrIgnore`, unique key, version 1, numeric payload); the Term 1 import (`Term1FreezeStep`) uses the same class, so imported and released snapshots have one shape. Parents see nothing while the row is `freezing`: `CompleteReleaseAction` flips `status` to `released` (and sets `level_terms.results_released`) in ONE update after the last chunk. A pair that cannot be frozen (mixed scheme versions, not calculable) is counted in `skipped_not_calculable` and never blocks the release. A failed job sets `failed` (audit `results.freeze_failed`, no error text); admin and release rights can retry (`RetryFreezeAction`), also a `freezing` row that has not moved for 10 minutes. Withdrawing during a freeze stops the job; it never flips a withdrawn row.
- Corrections (built, 3.8c): after release a mark changes only through `CorrectResultAction` (page `assessment/corrections`). One pupil, one subject: new component marks (0 to 100), a reason of 10+ characters, and the version the page showed for each cell (compare and swap; a stale cell refuses the whole correction and returns the stored cell, `MarkConflictException`). In ONE transaction: the live `numeric_scores` are updated, `CalculationService::liveResults` recomputes, `WriteSnapshotsAction::writeVersion` writes `snapshot_version = latest + 1` (the unique key stops two corrections taking one version), and a `result_corrections` row stores reason, who and the old and new marks per component (staff history; immutable). Older versions stay; readers take the highest version (`latest()`). A resend that changes nothing is a no-op (no version, no audit). A pupil with no snapshot yet (marks that arrived after the release) gets version 1 the same way. Who: `ResultCorrectionPolicy` = `results.save` plus a named role in scope (admin, super_admin everywhere; `head_of_primary` primary sections; `head_of_secondary` their secondary sections; deputies their band), re-checked inside the transaction; subject and class teachers never. Only a `released` row can be corrected (not freezing, not failed); a withdrawn release is corrected the same way, parents still see nothing, and the next release shows the latest version. The marks grid, clear and absence are refused for a section whose release row is freezing or released, withdrawn or not (`ReleaseGuard::assertMarksOpen`, 423 "Results are released. Use a correction."), even inside an edit window, so the live score cannot drift from the snapshots; reopening a term changes nothing here. Audit `results.corrected` holds ids and counts only (level term, section, version, cells changed, reason length); the numeric-score audit rows with values are not written for a correction.
- Parent read path (built, 3.8d): `ParentResults::forGuardian($user, ?$studentIds)` and `forChild($user, $studentId)` are the ONLY way a guardian's results are read (Phase 7 portal, and Phase 4 when a card goes to a parent). It returns, per linked pupil (`guardian_student` through `guardians.user_id`, pupil not `left`), the numeric result of each (level term, subject) whose section's `result_releases` row is `released` and not withdrawn, not held by `ReleaseHold`, at the latest snapshot version, as `subject, section_id, result_type` plus the snapshot payload (final, card_value, grade, descriptor, scores, absent, groups, parts). No version number, reason, correction, creator or older version is returned; ratings and comments are not included (Phase 4). Each child and each section is evaluated alone, in two queries however many children (plus one `ReleaseHold` call per level term). A freezing, failed or withdrawn release shows nothing, even if snapshots exist. `forChild` is refused (403) for a pupil the user is not a guardian of; a foreign id passed to `forGuardian` is ignored; an inactive user is refused. The guardian table has no ended-link column: removing a link deletes the row, so a former guardian reads nothing. Phase 4 and Phase 7 must not read `result_snapshots`, `CalculationService::results()` or `frozenResults()` for a parent, and must not add a parent route that skips this class; staff screens keep their own reads. Staff lists ask `ResultSnapshotPolicy::staffSectionIds($user)` once and filter in memory instead of one policy call per snapshot. Reads write no audit row and log no names or marks.
- Phase 4 report cards read marks only through `CalculationService::frozenResults($levelTermId, $studentIds)` (latest snapshot per pupil and subject, nothing computed) and only after checking that the section's `result_releases` row exists; a card for an unreleased section is a labelled draft.
- Assessment (planned): `grade_scales`, `grade_scale_bands`, `scores`, `ratings`. (`report_attendance` is built, see Attendance.)
- Comments (data model built, 3.6): `comment_rules` is one rule text per grade scale and grade label (unique, `{name}`, `{subject}` and `{grade}` only, plain text). `report_comments` is the whole-report comment, one row per student and level term (class teacher remark; secondary adds strengths, areas for improvement, an auto comment and framework codes). `subject_comments` is the same for one subject (secondary only; primary refuses it). Two tables, not one with a nullable subject, because a unique key with a NULL column lets duplicates in on MariaDB. Both carry `version` (compare-and-swap) and a nullable `entered_by` (NULL for imports). Writes follow the marks access and the entry window; the "report card generated" lock is a hook for Phase 4. Audit rows hold counts and lengths, never the text.
- Comment screens (built, 4a): `assessment/comment-rules` (create, edit, switch off; no delete route), `assessment/comments/class` and `assessment/comments/subject` (current term of the class's level; classes and subjects offered by the same `MarkAccess` rules the save uses). A page saves every changed row in one request (all or nothing for the text limits; a stale row is a per-row conflict), and "Suggest" is read-only: `SuggestCommentsAction` renders the active rule of the overall grade (class comment; fills `class_teacher_notes` for primary, `auto_comment` for secondary) or of the subject's grade (subject comment; `auto_comment`), writes nothing and audits nothing. `{subject}` in a whole-report rule reads "all subjects". Clearing a saved comment has no screen yet. The release lock (`ReleaseGuard`) still applies until 4d.
- Attendance (built, 5.1): `daily_attendance` (one row per student per school day: class, term, date, status present/absent/late/excused, note, `recorded_by` nullable, `version`; unique on student + date) and `school_closures` (start, end, reason). Weekends are never school days and need no row. "Today" is `Africa/Dar_es_Salaam`; the term is found from the date, never picked. Record = `attendance.daily.manage` AND (admin, super_admin, a `class_staff` row for the class, or a head inside their own sections, or a deputy inside their band: lower secondary, or IGCSE and A-Level, all secondary with `deputy.all_classes`, as for marks; 5.1b); `admission_officer` only views (`AttendannceAccess` is the one place to change that). Any day may be cleared by whoever may record the class: the rows move to `daily_attendance_trash` (class, date, term, cleared_by, purge_after = 90 days, payload of ids, statuses and notes, no names) in the same transaction, and can be restored with `trash.restore` AND the right to record that class; `php artisan attendance:purge-trash` (scheduled daily 03:45) is the only thing that deletes them. Changing a recorded earlier day is still admin only with a reason of 10+ characters; never-recorded days may be backfilled by class staff. Audit holds counts only. Legacy ids go in `legacy_id_map`.

  **Term totals (built, 5.3): `report_attendance`.** One row per student and term (unique), `days_of_school` and `days_absent` (both nullable, a blank is not a zero), a source per field (`auto`, `manual`, `legacy`), `updated_by` (nullable for imports). Rules, all in `Attendance/Support/TermTotals` (the compute) and `Actions/SyncTermTotalsAction`, `SaveTermTotalsAction`:
  - `days_of_school` = school days of the term (weekday, in the term, not in a closure) on which the student was on a roster (`AttendanceRoster::covers`, so a move day belongs to the new class) AND that roster's class had at least one saved record. `days_absent` = those days on which the student's own status is in `TermTotals::ABSENT_STATUSES` (`absent` only: late counts as present, excused is not absent). That constant is the one place to change the rule.
  - A sync never changes a number whose source is `manual` or `legacy`. It fills a blank field (whatever its source; the filled field becomes `auto`) and refreshes a number whose source is `auto`. A pupil with no counted school day gets no row (no register behind a number, so a card prints blank, never an invented 0). Typing a number marks only that field `manual`. Nothing is computed or written when a page, a register or a card is read: values change only on an explicit sync or edit.
  - A sync or an edit is refused when the class's `LevelTerm` is closed or `results_released`, unless an admin edit window is open (`TermGate`, the same rule as the register). Who: the right to record that class (`AttendanceAccess::canRecord`); view-only roles (reception) only see. A whole section is queued by someone who may record every class in it; the job re-checks each class. Audit: counts and ids (manual edits also keep the typed reason, as register corrections do), never a name or a register note.
  - **Phase 4 report cards read attendance ONLY from `report_attendance`** (`where student_id = ? and term_id = ?`), never from `daily_attendance` and never by computing on the fly, so a released card cannot drift. No row prints both numbers as blank; a zero prints as 0 and a NULL as blank, and they are different facts, so never turn one into the other. The card does not sync; if totals are missing the school syncs them on the Term totals page before approving the card.
  - The 293 held v1 day totals are importable later (slice 13d): nullable days and source `legacy` exist for them. Nothing is imported here.
  - Attendance exports (5.3) are three `ReportDefinition`s in the Attendance report group (class register over a date range, snapshot per date, student history), CSV and XLSX only, gated by `attendance.daily.view` with the register's class scope (not the marks scope), download still needs `files.download`; above 1,000 rows they are queued like every other export.
- Reporting: `report_templates`, `report_cards` (draft/approved/published/sent, pdf_path, data_hash), `report_dispatches`.
- Report cards (built, 4b): five layouts in `report_templates` (`ey_skill3`, `ey_skill4`, `primary_y1_2`, `primary_y3_6`, `secondary`; only `secondary` has `config.prints_attendance`; no layout prints an overall average). Head names, motto and school name are `settings` rows under `reports.*`; logos, stamp and signatures are `report_assets` (PNG or JPEG, 1 MB, private disk, sha256; slot `signature:<user id>` is a teacher's own). `GenerateReportCardAction` reads once (released section = `frozenResults`; otherwise live and `provisional`, with a DRAFT mark, never approvable), stores the payload on `report_cards` (personal data: hidden from JSON, never in audit rows) and queues `RenderReportCardJob`. `data_hash` covers the payload, which holds the template key and version, the sha256 of every image, the settings printed and the footer text; it holds no date, so a new version exists only when something printed changed. The printed date is the day the version is made (Africa/Dar_es_Salaam). Dompdf runs with remote files and PHP off; no gd means a `gd_missing` failure and no PDF; a secondary card shrinks 11 px to 9 px, then fails `too_long`. Preview: Reports > Report cards (`reports.generate` plus the whole class in scope). Batch, approval, dispatch: 4c to 4e.
- Carried over from v1: attendance, admissions, SIS (health, SEN, discipline, clearance), planning, homework, examinations, finance, messaging, branding, signatures, audit_events, trash_items.

## 4. Assessment engine
Every class has one assessment scheme (data, not code):
- Numeric weighted (secondary): CW1–3 25%, Mid 25%, End 50%; weights editable per section.
- Numeric primary (Years 1–6): primary percentage/grade rules from the Apps Script code (to confirm).
- Rating (primary CPA): Needs Improvement / Developing / Proficient per criterion.
- Competency (Early Years): Skill-4 (Junior, Senior A/B) and Skill-3 (Nursery).
- Cambridge scales: IGCSE/A-Level A*–U, Lower Secondary A–F (from comment_rules).
Marks grid, validation, grade calculation, comments and report layout all read the scheme.

## 5. Roles and permissions
spatie/laravel-permission roles with default permissions, plus per-user grants and revokes stored in
`user_permission_revokes` (permission_id FK). Section scoping via `user_sections` pivot (not spatie teams).

**14 canonical roles** (task 2.1):
`super_admin`, `admin`, `head_of_primary`, `head_of_secondary`, `deputy_lower_secondary`,
`deputy_upper_secondary`, `homeroom_teacher`, `assistant_teacher`, `subject_teacher`,
`exam_reviewer`, `print_coordinator`, `admission_officer`, `accountant`, `parent`.
(v1 `form_teacher` = `homeroom_teacher`. No CPA role; Music/Art/PE use `subject_teacher`.)

Role defaults (from spec):
- `super_admin`: all permissions.
- `admin`: all permissions except `trash.purge` and `sms.manage`.
- `head_of_primary` / `head_of_secondary` (same list): students full + SIS + settings + branding +
  homeroom.assign/manage + teaching_load + classes + subjects + admission full + attendance.daily full +
  planning full + accounts + parents + sms.send + trash.view/restore + rules + users.manage + reports.
- `deputy_lower_secondary` / `deputy_upper_secondary`: subset of heads (no settings/branding/SIS/admission.review/
  homeroom.assign/teaching_load/planning.manage; they do hold attendance.daily.manage, to record inside their band); same trash.view/restore.
- `homeroom_teacher`: students.view/add/edit/photo + attendance.daily full + planning.view/manage +
  results.save + reports.generate + examinations.submit.
- `assistant_teacher`: same minus students.photo, planning, and without deputy.all_classes.
- `subject_teacher`: students.view + results.save + planning.view/manage + examinations.submit.
- `exam_reviewer`: examinations.review.
- `head_of_primary` also has examinations.review (primary papers, own sections). Heads and deputies have examinations.windows.manage (their own sections).
- `print_coordinator`: examinations.print + examinations.edit_copies.
- `admission_officer`: admission.view/manage + students.view/add/edit/photo + attendance.daily.view.
- `accountant`: accounts.manage + parents.manage + students.view + sms.send.
- `parent`: no permissions, no section scope.

Permission constraints:
- `trash.purge` and `sms.manage`: super_admin ONLY. Refused on grant/role-default to any other user or role, even if the actor is super_admin.
- Never a role default below admin: `deputy.all_classes`, `files.download`, `sms.center`, `sms.audit.all`.
- Admin/super_admin-only defaults: `result_entry_sub_windows`, `sections.manage`, `users.edit_others`,
  `subjects.assign`, `management.assign_users`, `stream_transfer.manage`, `rollover.manage`.

Section rules:
- `head_of_primary`: early_years and primary only.
- `head_of_secondary` and deputies: lower_secondary, igcse, a_level only (primary refused).
- Assigning a secondary-only role to a user who already has a primary section is refused, and vice versa.
- Only super_admin may change a super_admin's sections.
- `exam_reviewer` is an extra role, only assignable to a head or deputy.

`reports.generate` from `homeroom_teacher`/`assistant_teacher` role works for primary/early-years
classes only. A direct per-user grant allows secondary. Heads/deputies/admin are not limited.
Enforcement deferred to task 1.6 when classes exist (open item in 03-plan.md).

**Access management (task 2.2)**
- Effective permissions: deactivated account → none; `super_admin` → all; otherwise (role defaults ∪ direct grants) − revokes.
  `EffectivePermissionService` is the only place that computes this.
- `roles.manage` (`super_admin`): edit role defaults. The `super_admin` role is not editable; `parent` gets nothing.
- `permissions.user.manage` (`super_admin`, `admin`): per-person grant, revoke, reset. Never on yourself (except `super_admin`),
  never on a `super_admin` unless you are one, never a permission you do not hold.
- `staff.roles.assign_limited` (`super_admin`, `admin`, heads, deputies): a non-admin holder may assign or remove only
  `homeroom_teacher`, `assistant_teacher`, `subject_teacher`, only for staff whose sections are a non-empty subset of their own,
  never themselves, an admin, a `super_admin` or a leader. The same rules apply when a class-staff assignment would add a role.
  Holders may also open a read-only staff view (name, job title, roles, sections, access history) for staff sharing a section.
- Pinned (`trash.purge`, `sms.manage`, `roles.manage`, `permissions.user.manage`): never added to or removed from a role in the UI;
  only `super_admin` may grant them per person (`trash.purge` and `sms.manage` never to a non-`super_admin`).
- Only `admin` or `super_admin` may grant, restore by reset, or toggle on a role a sensitive permission.
- `staff.manage` and `staff.roles.assign_limited` are sensitive: a grant needs a recent password confirmation and a reason of 10+ characters.
- Email verification is not enforced for now (`User` is not `MustVerifyEmail` and no route uses the `verified` middleware). Revisit it when the parent portal (Phase 7) opens.
- Import error reports and templates are limited to the uploader and need no `files.download`, because they hold only the uploader's own rows (the template holds no data).
- Only `admin` or `super_admin` may change another account's email, and only they may edit an admin or leader account.
  Removing the `super_admin` role also drops direct grants of `trash.purge` and `sms.manage`.
- Role and permission names must match the stored name exactly, including case.
- Only `super_admin` may change their own roles. Assigning `admin` or `super_admin` on the access screen needs password confirmation.
- Revoke and reset follow the grant rules: pinned by `super_admin` only, sensitive by `admin` or `super_admin` only.
- Parent-only accounts are never given a permission.
- A direct grant of `permissions.user.manage`, `roles.manage`, `staff.manage` or `staff.roles.assign_limited` requires 2FA.
- Staff import obeys the same rules as the screens: a row for an account the actor may not edit is an error at preview and again
  at commit; `super_admin` accounts are never updated by import, whoever runs it.
- Only the person who uploaded an import can commit it.
- A staff file that applies role changes, or sets sections for existing staff, needs password confirmation and a reason at upload;
  the reason goes into the audit row of each change. An import row for the uploader's own account is refused.
- Import rows pass the same field rules as the staff forms (`StaffFieldRules`). A refused row shows a plain message; the detail is logged.
- `staff.manage` and `staff.roles.assign_limited` can be added to a role other than `admin` only by `super_admin`.
- Creating an `admin`, on the form or by uploading a file that names the role, needs password confirmation.
- A non-admin holding `permissions.user.manage` may not grant, revoke or reset for an admin, `super_admin`, head or deputy.
- Sensitive keys, labels and the other lists live in `config/permissions_catalog.php`.
- A reason (10+ characters) is required for every revoke, role toggle, reset, pinned or sensitive grant, and role change made
  on these screens. Staff creation and import record none.
- `audit_events` is append-only.

All checks in Policies via `$user->can('module.ability')`; the UI only hides.
A permission-matrix test (task 2.3) covers every role × ability.

## 6. Exam and worksheet printing
Tables (from v1): `examination_windows`, `examination_submissions`, `examination_excuse_requests`.
Additions: `document_type` (exam|worksheet), `needed_by` date, print batches.
States: submitted → approved | rejected → printed. Rejected → resubmitted as new row with `revision_of`.
1. A head (own level), a deputy (own band) or an admin opens a window per section; teachers see a countdown.
2. Teacher uploads PDF (class, subject, type, copies, instructions).
3. Exam reviewer approves or rejects with a comment. Exams only: a worksheet goes straight to the print queue.
4. Print coordinator queue sorted by needed_by; batch; adjust copies (permission); mark printed with copies.
5. Notifications to the teacher on each change. Excuse requests when a teacher cannot submit.
Confidential: private storage, every download logged, never visible to students/parents.

## 7. Parent portal
One parent user ↔ many children in any section (guardians). Child switcher; reports, attendance,
homework, exams timetable, notices; family fee statement. Sibling matching prevents duplicate parents.

## 8. Security
Fortify throttling, password rules, 2FA (mandatory for admin and super_admin, optional for all other roles), session timeout; no default accounts
(first admin via artisan command); Eloquent bindings only; `$fillable` everywhere; Form Requests;
Policies on every action; CSRF; security headers (CSP, HSTS, X-Frame-Options, Referrer-Policy);
upload validation + private storage; audit log for marks/reports/students/fees/permissions;
`composer audit` and `npm audit` in CI; nightly off-server backups with restore tests.

## 9. Performance
Indexes on FKs and filters; eager loading (enable `Model::preventLazyLoading()` in dev); pagination;
cached lookups; queued heavy work; versioned assets. Targets: pages < 500 ms; class of reports < 2 min.

## 10. UI/UX
shadcn/ui on Tailwind with school colours; light/dark; Apple HIG principles (hierarchy, spacing, large
touch targets, restrained colour, plain language); role dashboards; keyboard-friendly autosaving marks
grid; mobile-first parent portal; WCAG 2.2 AA; text in translation files (Swahili later).

## 11. Migration
- v1 → v2: `php artisan legacy:import-v1` reads a second DB connection `legacy`, de-duplicates, maps
  text years/terms to IDs, merges parents into guardians (no parent logins before Phase 7; staff get an unusable password and must reset it), copies files; re-runnable;
  prints a reconciliation report.
- Primary Sheet → v2: `php artisan legacy:import-primary --file=<xlsx>` (dry run unless `--apply`, needs `--confirm-target` and `--actor`); day-first DOB parsing; Parent2Email.
- Matching by admission number, then email/phone, so siblings share one parent.
- Cut-over: parallel run, freeze old systems, final import, switch domain.

## 12. Testing and deployment
Pest feature tests per module, permission matrix, assessment engine unit tests. GitHub Actions on
every push: Pint, Larastan, Pest, `composer audit`, ESLint, TypeScript, build. Staging subdomain with
anonymised data. Deploy: CI builds `vendor/` and assets, uploads a release folder, runs migrations,
switches a symlink; rollback = switch back. Error tracking + uptime check.

- Report card class runs (built, 4c): `report_card_terms` (level term + section, `open` or `closed`; no row means closed; only admin or super_admin set it, with a reason of 10+ characters kept on the row and never in the audit) gates every card, single or batch (`term_not_open`; Term 1 is never opened by code). `report_card_batches` is one class run (`queued`, `running`, `done`, `failed`; counts, a `cursor`, the zip path and its 7-day expiry) and `report_card_batch_items` is one row per enrolled pupil (`pending`, `done`, `failed` with a short code). `GenerateClassReportCardsJob` copies the freeze job: 25 s budget, requeues itself from the cursor, re-checks the requester's access and the open term at the start of each run, prepares and draws each card on its own (`GenerateReportCardAction::prepare`), and a failed card keeps a code while the class goes on. Retry failed puts only failed pupils back to pending; a run that has not moved for 10 minutes may also be retried. The last step zips the ready cards as `<AdmissionNo>_<Name>.pdf` (alphanumeric only; `DRAFT_` in front when the results are not released) into `report-cards/zips/<uuid>.zip` on the private disk; `report-cards:purge-zips` (03:50 daily) deletes expired zips. The zip and single PDFs are served only through the policy, never a public URL; each download is audited by ids and counts. cPanel has no supervisor: a cron running `php artisan queue:work --stop-when-empty` every minute is required or batches stay queued.
- Report card approval and publishing (built, 4d-1 and 4d-2): approval and publishing are states of one card VERSION row (`draft`, `approved`, `published`, `sent` (4e writes it), `superseded`), with `approved_by/at`, `published_by/at`, `reversed_by/at`, `stale_at` and a hidden `last_reason`. New permission `reports.approve` (super_admin, admin, both heads, both deputies) plus `ReportScope` leader and the whole class in scope (`ReportCardPolicy::approveClass`, `approveSection`); homeroom, subject teachers and the front desk never approve. `ApproveReportCardsAction` approves only when the term is open, the PDF is ready, the card is not a provisional DRAFT, the class comment (`class_teacher_notes`, every layout) is on it, and a rebuild gives the same `data_hash` (otherwise a new draft version is made and nothing is approved). Rebuilding costs queries, so a request works for 20 s (always at least one pupil) and returns how many remain. `PublishReportCardsAction` publishes the latest approved, not stale version and sets older approved or published versions of that pupil to `superseded` in the same transaction; it sends nothing (4e). `ReverseReportCardsAction` is unpublish (published to approved) and withdraw approval (approved to draft, a head's unlock), each with a reason of 10+ characters kept on the row; every audit row holds ids, versions, counts and the reason LENGTH only. Card lock (`CardLock`, replaces `ReleaseGuard::assertNotReleased` at the six comment, CPA and skill sites): where cards are OPEN for the section and term, a pupil's comments and ratings are refused while ANY version of their card is approved, published or sent (an older published version still locks when a newer draft exists; a head unpublishes and withdraws to unlock), and pupils without an approved card stay editable even after release; where cards are not open (Term 1) the old section-wide rule applies unchanged. Marks never use it: they keep `assertMarksOpen` and the 3.8 corrections. A mark correction or a newer version sets `stale_at` on the approved or published row. Closing a card term (`SetReportCardTermAction`) is refused while any approved, published or sent card exists for that section and term ("unpublish and withdraw the approval first"), so closing can never switch the lock off under a live card; a term that never had cards (Term 1) keeps the legacy behaviour. Screens (4d-2): the class page shows one pill per pupil (Ready, Draft, Approved, Published, Needs re-approval, Failed) and, for leaders only, Approve, Publish, Unpublish and Withdraw approval for the class plus a Whole section menu; the `run` prop is deferred and carries `can_approve` and `can_approve_section`, and the result of the last request reaches the screen as `flash.approval` (counts only), so an approve that stopped at its 20 s budget reads "Approved 12, 18 remaining, press Approve again". Unpublish and Withdraw ask for a reason of 10+ characters. The comment, CPA and skills grids add `locked` to a pupil row whose card is approved (only where cards are open) and show a "Locked: card approved" chip with that row's inputs off; the 423 guard in the write actions is unchanged. `parent/report-cards` lists a guardian's children and their published cards with a download button (no marks), through `ParentReportCards` only; its menu entry shows only for accounts linked to a guardian record (`auth.is_guardian`).
- Staff card versus parent numbers (rule, 4d): a guardian reads the PUBLISHED card exactly as approved, and `ParentResults` returns the LATEST snapshot, so after a correction the two differ until a head approves and publishes the new version. The staff page shows "Needs re-approval" for such a pupil; guardians get no warning and keep the published version (a head may unpublish). Where cards are open for a section and term, `ParentResults` shows that term's numbers only once the pupil's card is published or sent; a term whose cards are not open (Term 1) is untouched. `ParentReportCards` is the only read path for a guardian's cards: linked, active pupils only, the newest published or sent version, `ReleaseHold` respected, every miss a 404, download from the private disk with no-store headers and an id-only audit row (signed expiring links: 4e).
