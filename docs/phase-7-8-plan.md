# Phases 7 and 8: parent portal (core first), planning and homework. PLAN ONLY

Status: DRAFT for owner approval. Nothing here is built. Branch `task/7-8-portal-planning-plan` (planning only), from `origin/master` 37742ec (PR #139 included). Fake DBs only; no database command was run for this plan (runtime facts are in section 17).

Read: CLAUDE.md, docs/01-prd (4.6, 4.10, 7.5), 02-design (sections 5, 6, 7, 3 parent read path, 4d paragraphs), 03-plan (Phases 6 to 8), 05-security-checklist, 06-lessons, ui-redesign-status, skill `amis-ui-standards` in full, `plan-conformance`, guardians module, `ParentResults`, `ParentReportCards`, `StudentPolicy`, `ReportCardPolicy`, `GuardianPolicy`, `AttendanceAccess`, `MarkAccess` (header), `AllowedNavigation`, `HandleInertiaRequests`, `LoginRequest`, `NewPasswordController`, `RolesAndPermissionsSeeder` (planning, guardians, parents rows), `config/permissions_catalog.php`, `DemoPeople` (parent accounts), v1 files listed in section 1.

**Skill numbering:** master's copy of the skill is already one consistent document (one section 12 "Profiles", one 13 "Import screens", sections 17 to 20 are Look, Buttons, Shared components, Class run). #116 is merged; nothing to reconcile.

**Nav has landed:** PR #139 (`AllowedNavigation`) is on master. It is a DENY list (`deniedFor`) read by the browser, and on any error it falls back to the full menu (`HandleInertiaRequests::deniedNavigation`). That is fine for staff (routes still enforce) but is NOT acceptable as the thing that keeps staff menus away from parents, so the portal gets its own layout with no staff menu at all (section 4). Staff entries I add go in `navigation.ts` plus one line in `AllowedNavigation::deniedFor`, as the file's own header says.

---

## 0. What changes in your brief, in one screen

1. **Three flows stay separate.** (1) Homework and worksheets posted for the portal (8b, 7b). (2) Worksheets to PRINT: hook only, Phase 6 builds it, no reviewer. (3) Exams: Phase 6, reviewer then coordinator, parents never see them.
2. **Parents without an email** need a schema change: `users.email` is NOT NULL unique today and `LoginRequest` demands an email. I propose nullable `users.email` plus a unique nullable `users.login_phone` (section 6).
3. **Your brief says "no email in this phase" and also wants email activation and reset.** I need one decision (Q1). I recommend allowing exactly two transactional emails (invite link, password reset), nothing else. The design also works with zero emails (staff hand over a one-time code for everyone).
4. **7a is too big for one PR.** Split into three (7a-1 identity and activation, 7a-2 portal shell, report cards, results, photo, 7a-3 attendance, settings, empty states). April only depends on these three.
5. **Worksheet "no reviewer" contradicts the PRD** (section 12 lists the doc edits; I will make them only after you approve).
6. **Deputy band:** `User::scopedSections()` gives a deputy ALL three secondary sections, not their band. Approval "within band" must use the `MarkAccess::DEPUTY_BANDS` rule (same as attendance and release). A test makes a lower-secondary deputy fail on an IGCSE plan.

---

## 1. v1 check

Cited only files I opened this session: `docs/legacy/v1_schema_structure_only.sql` (CREATE blocks for the tables below), `AMIS-GRADEBOOK-LEGACY-CODE/amis-gradebook-new` (`migrations/add_lesson_planning.sql`, `migrations/migrations_homework.sql`, `includes/homework.php`, `api/homework.php`, `api/homework_download.php`, `parent/homework_download.php`, `parent/index.php`, `includes/accounts_portal.php` (parent tables, `parentActor`, `parentChildren`, attendance summary), `api/parents.php`, `includes/planning_scope.php`, `includes/planning_approval.php`, `includes/permissions.php` (planning rows), `views/planning_overview.php`, `api/approve_plan.php`, `api/save_lesson_plan.php`, `SCHEMES_OF_WORK_AND_LESSON_PLANS_SPEC.md` sections 2, 7.1, 7.4). Primary Apps Script (`amis-gradebook/src`): file names listed and searched by keyword in the planning and portal sense only; I did NOT open any file whose name suggests parent data (`09_ParentNames`, `11_FillYear6AParentEmails`, `parentphonemigration`, `Migrationdata`, `00_MigrationData`).

| v1 thing | Who could do what | Statuses / files / what parents saw | Keep in v2 | Drop or change |
|---|---|---|---|---|
| `parent_accounts` (email unique, `password_hash`, `force_password_change`, `last_login_at`, `is_active`, `last_credentials_sent_at`) and `parent_student_relations` (parent, student, relation, is_primary) | `parents.manage` (heads, deputies, accountant) created accounts, `api/parents.php` generated a RANDOM PASSWORD, stored its hash, EMAILED it in plain text and also returned it in the JSON to staff (`send_credentials`, `send_credentials_all`) | Parent logged in by email only (`parent/index.php`), forced change on first login, 6 attempts per 5 minutes | Account per guardian with `last_login_at` idea (KPI "never signed in"); forced password choice at first use; relation and is_primary (already in `guardian_student`) | **Never** a stored or mailed password (brief). Replaced by single-use activation tokens. No staff-visible passwords. Phone login added (v1 had none) |
| Portal tabs (`parent/index.php`): Attendance, Report Card, Invoices, Fee Structure, Messages (from the Accounts office), Documents, Homework | Parent saw only own children (`parentOwnsStudent`, `parentResolveChild` falls back to the first child on a bad id) | Attendance = live totals + last 30 `daily_attendance` rows **with the staff note**; report tab showed marks directly; no exam timetable, no notices | Child cards, attendance totals, report card, homework tab | **Bad id must 404, never fall back to another child.** Hide staff notes from parents. No marks outside the 4d rule. Fees/messages wait for Phase 10/11. Exam timetable and notices are new in v2 |
| `student_homework` (one file per row, NOT NULL; `stream` label; no status; no approval) | `api/homework.php`: roles `super_admin`, `head_of_secondary`, both deputies, `subject_teacher`, `form_teacher`, `homeroom_teacher` (Head of Primary absent, primary not covered). Create: leaders or teachers allocated to the class and subject, homeroom owner any subject. Edit/delete: author or leaders in scope | One file, 2 MB, extension-only whitelist (14 types incl. zip), stored under `uploads/homework/` (web root), original name kept, hard delete + `unlink`, optional "notify parents" email, parent download = linked child in that class and enrolled in the subject. Overdue = display only | Title, instructions, due date, class + subject, attachment, optional-subject targeting (`student_subjects`), author edits own, leaders moderate, overdue as display | Several files per post; MIME + extension + size checks; private disk; every download logged; withdraw not delete; **no email to parents** (Phase 11); no zip; **fail closed** when an optional subject has no enrolment rows (v1 showed everything); include Head of Primary and primary classes; drop the free-text `stream` (class register is the target) |
| `schemes_of_work` (row per week: topic, objective, activities, resources, remarks) | `planning.manage`: own class any subject, or allocated subject; `planning.manage_all` heads and deputies in band; approve = `planning.approve` in class scope | Status `draft, submitted, approved, rejected`, `approval_note`. Unique per year, term, class, subject, week | The whole shape, per class and subject and term, all sections incl. primary | Text year/term columns become ids. Approval only from `submitted`. Editing an approved plan silently kept `approved` in v1: v2 reopens it as draft |
| `lesson_plans` (+ `lesson_plan_objectives`, `lesson_plan_framework_codes`, `framework_codes`) | same gate | Free-text objectives AND an objectives table AND a code pivot (duplicated) | Timing, framework ref, objectives, success criteria, whole/group/individual activities, resources, evidence of achievement, differentiation, homework extension, framework codes | One structure for objectives and success criteria (rows, not also text columns). `assessment_objective_links`/evidence-to-marks and Word/PDF export are **deferred** (section 13). v1 code seed has "Characterising" twice and no "Specialising": seed only from a list you confirm (Q10) |
| Approval flow (`planning_approve`) | Any `planning.approve` holder in class scope; **no check that status is `submitted`, no block on approving your own plan**; reject required a note; spec said reject returns plan to draft but the code set `rejected` | | Reject needs a note; scope check | State machine with row lock; approver cannot be the author; transitions in section 8.4 |
| Planning overview (`views/planning_overview.php`) | Admin read-only: pending approvals, per-teacher counts (only the roles subject, form and homeroom teacher; no heads' own plans) | | KPI + pending queue + coverage idea | Missing-plans by assignment (class x subject), not by teacher role |
| Primary Apps Script | **Silent** on planning, homework, notices, parent portal (only parent names, phones and emails for the sheet and report templates) | | Nothing to carry | Ask where wrong: Q15 (does primary have any paper scheme/planning routine we should model?) |

Where v1 is silent and I decided: notices (new), exam timetable (new), sessions screen (new), fees (waits for Phase 10).

---

## 2. Scope split and PR order (one PR open at a time, none merged by me)

| PR | Content | Depends on |
|---|---|---|
| **7a-1** Identity and activation | Login by email or phone, `users` changes, `portal_invites`, staff "Portal access" card and invite dialog, public activate page, password reset path, audit, parent-only default-deny middleware and landing redirect, route sweep as a parent | none |
| **7a-2** Portal shell | `PortalLayout`, child switcher, family overview, `OwnChildren` reader + `ParentChildPolicy`, child photo route, Report cards tab (wraps 4d), Results tab (`ParentResults`) | 7a-1 |
| **7a-3** Attendance, settings, empty states | Attendance tab, Exam timetable empty, Fees "coming soon", Notices empty (or 7b), settings (profile, password, 2FA, sessions) | 7a-2 |
| **8a-1** Schemes of work | tables, policy, CRUD, list + week view, KPI | none (can run in parallel only if you approve two open PRs; default: after 7a-3) |
| **8a-2** Lesson plans + approval | lesson plans, objectives, codes, state machine, approvals queue | 8a-1 |
| **8a-3** Heads' view | missing plans, coverage, KPI | 8a-2 |
| **8b** Homework and worksheets | tables, uploads, staff screens, authorized download, withdraw | none for data; portal read in 7b |
| **7b** Portal homework tab (+ notices if approved) | read-only per child, downloads | 8b, 7a-2 |

Order I recommend: 7a-1, 7a-2, 7a-3 (parents by April), then 8a-1..3, 8b, 7b.

---

## 3. Roles matrix (what I will prove with tests)

Role defaults from the seeder today (read): `planning.view` = admin, super_admin, both heads, both deputies, homeroom, subject. `planning.manage` = same minus deputies. `planning.manage_all` and `planning.approve` = admin, super_admin, heads, deputies. Assistant teacher has none. Parent has no permission and never can be granted one (`GrantPermissionAction`).

| Actor | Portal | Planning view | Planning write (draft, submit, reopen) | Approve / reject | Homework post / edit own | Homework withdraw others | Homework file download |
|---|---|---|---|---|---|---|---|
| Parent-only | own children only | no | no | no | no | no | own child's class posts only (portal) |
| Subject teacher | no | own (class, subject) assignments | same | no | own assignments | no | own and assigned scope |
| Homeroom teacher | no | own class, any subject (Q4) | same | no | own class, any subject (Q4) | no | own class |
| Assistant teacher | no | no (design: "no planning") | no | no | no (Q5) | no | no |
| Head of Primary / Secondary | no | own sections | own sections (`planning.manage`) | own sections, not own plan | own sections (Q5) | own sections | own sections |
| Deputy lower / upper secondary | no | own band (`DEPUTY_BANDS`; `deputy.all_classes` widens) | no (no `planning.manage`; `manage_all` edit = Q6) | own band, not own plan | no | own band | own band |
| Admin / super_admin | no | all | all | all, not own plan (another admin) | all | all | all |
| Accountant, admission officer, reception, print coordinator, exam reviewer | no | no | no | no | no | no | no |
| Staff who is also a guardian | portal entry in staff menu; staff layout kept | as their staff role | | | | | |

Tests sign in as each role built the same way as `RoleScopedExperienceTest` (the `*World` helpers) and request: other classes, other subjects, other sections, another band (lower-secondary deputy on an IGCSE plan), another family's child by student id, and cards/posts/attachments by uuid. One extra smoke test runs `demo:seed` in a throwaway test DB only if `DemoDataSeederTest` already does so cheaply (not checked, section 17). Every miss for a parent is a 404, never a 403 (no existence leak).

---

## 4. Portal isolation (7a-1) and the parent-only experience

- **Parent-only** = active user whose only role is `parent` (and no direct permission; direct grants are already refused). Staff who are also guardians are NOT parent-only.
- **Default-deny middleware** `EnsureParentPortalOnly`, appended to the `web` group so it covers routes in every module and any later one. For a parent-only user it allows ONLY an allow-list of route names: `portal.*`, `parent.report-cards.*`, `settings` routes needed (password, two-factor, profile view, sessions, appearance), `password.confirm*`, `logout`, `two-factor.login`. Anything else: 404 for GET, 403 for writes. A new staff route added in 2028 is therefore denied to parents without anyone remembering. Test: iterate every registered route as a parent-only user via `RouteSweep` and assert every non-allow-listed route is refused (deny-by-default sweep, like the existing one).
- **Landing:** `/`, `dashboard`, post-login `intended`, and post-2FA all send a parent-only user to `portal.home`. `redirect()->intended()` is filtered through the same allow-list so a parent cannot be sent to a staff URL.
- **Layout:** `layouts/portal-layout.tsx` (new), no sidebar, no `navigation.ts`, no global search, no staff terms. Shared props for parent-only users carry no `navigation.denied`, no abilities (already empty), and only their own children. Phone: top bar with child switcher + bottom tab bar (Home, Results, Reports, Attendance, More); desktop: top tabs. Respect WCAG 2.2 AA: 44 px targets, focus never hidden under the sticky bar (`scroll-padding`), visible focus ring token, no hover-only content, `autocomplete` and paste allowed in the login and code fields (3.3.8), no CAPTCHA.
- **Cache:** every portal response sends `Cache-Control: private, no-store` (shared phones). Inertia partial props are per user.
- **Child switcher:** one parent, many children, any section. The selected child is in the URL (`/portal/children/{id}/...`); an id that is not theirs returns 404, never "first child" (v1 fell back to the first child).
- **Family overview (`/portal`):** one `ListCard` of children: photo, name, class, section, and chips from real data: attendance this term (ring or "No register yet"), latest published card ("Report card ready"), homework due this week (7b), unread notices (if built). No marks on this page.

### One reader for child ownership
`App\Modules\Identity\Support\OwnChildren` is the ONLY reader of "which pupils are mine": one query (`guardian_student` joined to `guardians.user_id`, pupil `active`, current enrolment), memoised per request. `ParentChildPolicy` (a marker-class policy like `ResultSnapshotPolicy::viewForGuardian`, **not** a second policy on `Student`, so `StudentPolicy` stays as is) gives `viewChild(User, int $studentId)`. The photo, attendance and homework readers call it. `ParentResults` and `ParentReportCards` stay the only paths for their data and are not copied. A `PortalCoverageTest` greps the portal controllers and fails if one reads `result_snapshots`, `report_cards` or `daily_attendance` outside the three reader classes.

### Child photo
Guardians fail `StudentPolicy::view` (kept). New route `portal/children/{id}/photo` serving the same private file through `ParentChildPolicy`, `nosniff`, `private, no-store`, 404 on any miss. The staff `students.photo` route is untouched. Then `PersonAvatar` can show a photo in the portal, fixing the "no photo on purpose" note in the UI status file.

---

## 5. Portal screens and rules (7a)

| Tab | Source | Rule |
|---|---|---|
| Report cards | `ParentReportCards` (4d), download `parent.report-cards.pdf` (kept; signed links are 4e) | List shows term, date, a download button. No marks, no comments. Held (fee hold) = not shown |
| Results | `ParentResults::forChild` | Term 2 numbers only after the card is published or sent; Term 1 closed archive as today (4d rule inside the class). Empty: "Results appear once the school publishes the report card" |
| Attendance | new `PortalAttendance` read (only after `ParentChildPolicy`) | Term selector (terms where the child has rows). Totals: present, late, absent, excused, days recorded, from `daily_attendance`. Recent days: last 14 recorded days, **status and date only, no staff note** (v1 showed notes; they can be sensitive, Q8). Never invents a 0%: nothing recorded = "No register yet" |
| Exam timetable | none until Phase 6 | "No exams scheduled yet". No query, no table. Students and parents never get exam papers: no parent route can name an examinations controller, and the sweep proves it once Phase 6 adds routes |
| Fees | none (no fees tables exist in v2; Phase 10) | "Fees coming soon" card. No amounts |
| Homework | 7b | read-only list per child by due date, attachments |
| Notices | 7b (Q9) | honest empty state until then |
| Settings | existing controllers | profile (name, class of account; contact shown read-only: "ask the school office to change"), change password (existing `PasswordController`), 2FA optional (existing), **sessions** (new: list from the `sessions` table with device and last active, "Sign out other devices" deletes the other rows of this user, audited) |

**Live totals vs the card:** the portal shows live per-status counts from `daily_attendance`. The report card prints `report_attendance.days_absent` (absent only; late counts as present; excused is not absent; filled by sync, edit or import, and frozen in the card's payload). They can differ until the school syncs term totals. The attendance tab says "Live register. Your child's report card shows the term total the school confirmed." and never reads `report_attendance` (the card remains the only reader of it).

---

## 6. Parent login, activation and reset (the heart of 7a-1)

### Identity model
- `users.email`: becomes **nullable** (still unique; MariaDB allows many NULLs). `users.login_phone` varchar(20) nullable **unique**, canonical E.164 produced by `GuardianMatcher::normalisePhone` (the one normaliser, lesson learned). `users.last_login_at` nullable (activation KPI). Rule in code: staff must have an email; a parent needs email or login phone.
- **Never authenticate against `guardians.email/phone`.** Those are editable contact data. Login identifiers live on `users` only. Editing a guardian's contact changes nothing about the login; the guardian-update action also revokes any open invite for that guardian.
- Places that assume an email exists (all updated and tested in 7a-1): `LoginRequest` (field becomes `login`: contains `@` = email, else phone), throttle keys (email key becomes identifier key), `PasswordResetLinkController`/`NewPasswordController` (email parents only), `password_reset_tokens` (keyed by email, so phone-only parents never use it), `ProfileController` (parent branch), staff create/import (still require email: add a test), `StaffEmailChangedNotification`, user lists and global search display, `UserFactory`, `Notifiable` mail routing (a user without email must not be mailed: `routeNotificationForMail` returns null and the invite action refuses), demo seeder (it inserts users directly).
- Login screen: one field "Email or phone number". Same timing-equalised check as today (`DUMMY_HASH`), same generic failure message, `throttle:login` plus a per-identifier limit (20/hour as now).

### Activation (invite)
Table `portal_invites` (section 9). Rules:
1. **Who may invite:** `guardians.manage` AND `parents.manage` AND `GuardianPolicy::update` for that guardian (child in the actor's scope). Today that is admin, super_admin, both heads, both deputies. The admission officer has `guardians.manage` but not `parents.manage`, and the accountant the reverse, so neither can. Q2 asks whether to give `parents.manage` to the admission officer (the likely person to activate 240 families).
2. **Preconditions** (refused with a plain message, audited as a refusal count only): the guardian has at least one linked active child; the guardian has an email or a phone; no other `users` row already holds that email or login phone; no OTHER guardian row has the same canonical email or phone (duplicate record: "merge the records first", `GuardianMatcher` already finds them); the guardian is not already activated (`guardians.user_id` null).
3. **Two channels, same token logic.**
   - *Email link* (if Q1 = yes): token = 32 random bytes, base64url, **stored only as sha256**, expires in 7 days, single use. Mail: the standard branded invite with a link to `/portal/activate/{token}`. Contains no password, no child names.
   - *Code* (guardians with no email, or any guardian if Q1 = no): an 8-character code from an unambiguous alphabet, **shown once** to the staff member in the invite dialog (copy and print buttons), stored only as a hash, expires in 72 hours, single use. The parent opens `/portal/activate`, types the phone number or email the school holds plus the code. Brute force: 5 wrong attempts lock that invite (the staff member must issue a new one), plus a per-IP throttle. The code is never emailed or sent by SMS and is never retrievable again.
4. **Accepting** (inside one transaction with a lock on the invite row): token valid, not used, not revoked, not expired, attempts under the cap; the guardian's CURRENT email/phone must still equal the snapshot taken when the invite was issued (otherwise the invite is dead: "ask the school for a new invite"); no user exists for that identifier. Then: create the `users` row (name from the guardian, identifier from the snapshot, `is_active` true, password CHOSEN BY THE PARENT with the existing password rules), assign role `parent`, set `guardians.user_id`, set `email_verified_at` only for the email channel (the click proves the mailbox; the code proves nothing about an email, and phone is never "verified" without SMS), mark the invite used, log the parent in, audit. No password is ever generated, stored, shown or sent.
5. **Collisions:**
   - *Two guardians, one family, different identifiers:* two accounts, each sees all linked children. Fine.
   - *Two guardians sharing an email or phone:* refused at invite (rule 2).
   - *Guardian is already a staff member* (email matches a staff user): the invite is refused ("this person already has a staff account"); an **admin or super_admin** may instead "Link to the existing staff account" (one confirmation dialog, audited): sets `guardians.user_id` to the staff user, no new user, no password change, no role change; the person gets the portal entry in their staff menu and their 2FA rules unchanged.
   - *Child linked later to an already active guardian:* access to that child begins immediately through `guardian_student`. `LinkGuardianAction` already audits; I add a warning in the link dialog ("this parent can already sign in and will see this child at once") and an audit action `portal.child_linked` with ids. Removing the link removes access at once (the row is deleted).
6. **Revoking:** staff with the same rights may revoke an open invite (audited). Deactivating a guardian's account uses the existing deactivate flow (sessions deleted by `EnsureUserIsActive`).
7. **Takeover review (lesson "a permission that can now be granted reaches every route that checks it"):** the routes that can change who gets in are: guardian edit (contact), link/unlink student, invite, link to staff account. Each is audited with ids only. Contact edits never change a login. Changing a parent's login email/phone later is `admin`/`super_admin` only, existing `UserPolicy::update` rule, plus a new test that a head with `parents.manage` cannot do it.

### Password reset (email only now)
- Parent WITH email: the standard forgot-password flow (`password.email`, throttled, same generic response whether or not the address exists). A reset link is the second transactional email (Q1).
- Parent WITHOUT email: no self-service reset (no SMS until Phase 11). Staff issue a fresh **code invite** ("Reset access": revokes the user's other sessions, issues a code bound to the same login phone; the parent chooses a new password). This is the same dialog, the same audit, and it never shows a password. Reason of 10+ characters (length stored only), like other sensitive flows.
- Phase 11 later adds "send reset code by SMS" on the same table (the `channel` enum gains `sms`).

### Email verification
The design note says "revisit when the parent portal opens". Decision proposed: **not enforced** (`MustVerifyEmail` stays off), because invite-by-email already proves the mailbox and a phone-only parent has none. `email_verified_at` is recorded only for the email channel. Parents cannot change their own login identifier in this phase.

### 2FA
Optional for parents (existing Fortify screens inside the portal settings). The invite flow does not depend on it.

---

## 7. Phase 7 PR detail

### 7a-1 Identity and activation
Files (new unless "edit"): migration `add_portal_login_to_users`; migration `create_portal_invites_table`; `Identity/Models/PortalInvite.php` (+ factory, `casts`, `$fillable`); `Identity/Policies/PortalInvitePolicy.php`; `Identity/Actions/IssuePortalInviteAction.php`, `AcceptPortalInviteAction.php`, `RevokePortalInviteAction.php`, `LinkGuardianToStaffUserAction.php`; `Identity/Http/Controllers/PortalInviteController.php` (staff), `PortalActivationController.php` (guest); Form Requests; `Identity/Support/PortalIdentifier.php` (email/phone detection, one place); edit `LoginRequest`, `AuthenticatedSessionController`, `UpdateGuardianAction` (revoke invites on contact change), `LinkGuardianAction` (audit + warning prop), `HandleInertiaRequests` (parent-only shape), `bootstrap/app.php` (middleware), `routes/web.php` (dashboard redirect), `routes/auth.php`; pages: `pages/auth/login.tsx` (edit label), `pages/portal/activate.tsx`, `pages/guardians/*` (Portal access card), `pages/identity/portal-access.tsx` (list: Not invited, Invited, Active, Never signed in; KPI strip from real counts; `ListCard`, `QuickChips`, `DataTable`).
Routes (all new names `portal.*` or `guardians.portal.*`): `GET/POST portal/activate` (guest, throttled), `GET portal/activate/{token}` (guest), staff: `POST guardians/{guardian}/portal-invites` (issue), `DELETE guardians/{guardian}/portal-invites/{invite}` (revoke), `POST guardians/{guardian}/portal-link-staff` (admin), `GET identity/portal-access` (list, `parents.manage`).
Abilities: no new permission keys. `guardians.manage` + `parents.manage` + `GuardianPolicy::update`.

### 7a-2 Portal shell, report cards, results, photo
Files: `layouts/portal-layout.tsx`, `components/portal/{child-switcher,portal-tabs,family-card}.tsx`; `Identity/Support/OwnChildren.php`, `Identity/Policies/ParentChildPolicy.php` (+ provider registration); `Core` or `Identity` `Portal/Http/Controllers/{PortalHomeController,PortalChildController,PortalPhotoController,PortalResultsController}.php`; pages `portal/{home,child,results,report-cards}.tsx`; the existing `parent/report-cards` page becomes the Report cards tab (route names kept, URL moved under `/portal`, old URL redirects).
Routes: `portal` (home), `portal/children/{id}` (overview), `portal/children/{id}/{reports|results}`, `portal/children/{id}/photo`.

### 7a-3 Attendance, settings, empty states
`Attendance/Support/PortalAttendance.php`; pages `portal/attendance`, `portal/exams` (empty), `portal/fees` (placeholder), `portal/notices` (empty unless 7b), `settings/sessions`; `SessionsController` (list, sign out others).

### 7b Portal homework (+ notices)
After 8b. `HomeworkAccess::forChild` feeds a read-only tab; downloads through the parent route. Notices (Q9): table `notices` (title, plain-text body max 2000, audience `all|section|class`, section_id/class_id, publish_at, expires_at, status `published|withdrawn`, created_by), written by admin, super_admin, heads (own sections) and deputies (own band) only, read by parents whose child matches. New permission `notices.manage` (an ADDITION, needs your OK). No attachments, no push, no SMS, no email.

---

## 8. Phase 8: planning and homework design

### 8.1 Access (`PlanningAccess`, modelled on `MarkAccess`, one place for both planning and homework)
- `canWrite(class, subject)`: `planning.manage` AND (admin/super_admin, OR a teacher assignment for that class, subject and current year, OR homeroom (class_staff role homeroom) of that class [Q4], OR head of the class's section). Assistant: never.
- `canView(class, subject)`: `planning.view` AND (the above, OR a deputy of the band, OR any head/admin in scope). View never includes other teachers' DRAFTS for teachers (v1: drafts private): teachers see their own drafts plus others' approved; leaders see submitted and later, and drafts only when they hold `manage_all` in scope [Q6].
- `canDecide(plan)`: `planning.approve` AND leader in scope (heads: own sections; deputies: `DEPUTY_BANDS`, widened by `deputy.all_classes`; admin all) AND `plan.owner_id != actor` AND status `submitted`. Checked in the Action via `Gate::forUser($actor)->authorize(...)` first, state checked inside the transaction after `lockForUpdate` (lessons 3 and 8).
- The deputy band bug (point 1 above) is solved by calling the same band helper as attendance, never `scopedSections()`.

### 8.2 Tables (section 9 has columns). Scheme row per week, lesson plan per lesson, objectives as ordered rows, framework codes as a pivot.

### 8.3 Screens (8a)
- **Planning list** (`/planning`): KPI strip (Drafts, Awaiting approval, Approved, Returned; real counts in the viewer's scope and the current term), one `ListCard` with filters (class, subject, status, week), quick chips with counts, and a **Week view** toggle (weeks as rows, each cell the status chip for that class and subject; a calendar of weeks, no day grid). Year and term are read-only text for non-admins.
- **Scheme editor** (`/planning/schemes/{class}/{subject}`): FormPage, weeks as rows (topic, objective, activities, resources, reflection, week dates), per-row save (compare-and-swap `version` like marks), "Submit weeks" bulk.
- **Lesson plan form** (`/planning/lessons/{id}`): FormPage `layout="sections"` (Basics, Objectives and success criteria, Activities (whole, group, individual), Resources, Evidence, Differentiation, Homework extension, Framework codes). Pre-fills topic and objective from the scheme week (v1 behaviour).
- **Approvals** (`/planning/approvals`): leader queue: submitted items in scope, Approve and Reject (note required, 10+ chars) via `ConfirmDialog`; row `StatusPill`.
- **Missing plans** (`/planning/missing`, 8a-3): for every teacher assignment in scope, current term: no scheme weeks, none submitted, none approved; filter by section; "Remind" is NOT built (Phase 11).

### 8.4 State machine (every transition is an Action, audited with ids and status names)
| From | To | Who | Condition |
|---|---|---|---|
| (new) | draft | writer | |
| draft, rejected | submitted | owner or writer | non-empty required fields |
| submitted | draft | owner | "Withdraw submission" |
| submitted | approved | leader in scope, not owner | locked row |
| submitted | rejected | leader in scope, not owner | note 10+ chars |
| approved | draft | owner or `manage_all` leader | "Reopen to edit"; clears approval, audited; v1 let edits slip through unchanged |
| draft, rejected | deleted | owner | only never-submitted drafts (hard delete) |
Approved and submitted rows are never edited in place and never deleted.

### 8.5 Homework and worksheets (8b)
- **Post** = title (200), instructions (plain text, 4000; rendered escaped), kind `homework|worksheet`, class + subject, optional due date (required for homework, optional for a worksheet), 0 to 5 attachments. Term from the current term of the class's level (never typed).
- **Targets:** class = pupils with an active enrolment in it; if `subjects.is_optional`, only pupils with a `student_subjects` row for that subject. Optional subject with no rows = nobody sees it and the teacher sees "0 pupils enrolled". The target query is ONE shared scope used by the portal read, the staff "visible to N pupils" count and the download check.
- **Edit and withdraw:** author edits title, instructions, due date, attachments (add, remove = detach and keep the file); leaders in scope and admin may withdraw others' posts. Withdraw = `status withdrawn`, reason (10+), who and when, parents lose it at once, files stay on disk (no hard delete; a purge is a later chore). Audit rows hold ids, changed field NAMES, and the reason length, never text.
- **Late and overdue:** display only, computed in Africa/Dar_es_Salaam ("Due today", "Overdue" as pale chips). No effect on access.
- **Download controller:** one `HomeworkAttachmentController` with two routes (staff and portal), both through `HomeworkAccess` (scope + target query), every miss 404 for parents, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, `private, no-store`, throttle, audit `homework.downloaded` with ids (attachment, post, student when a parent). Files are never reachable by URL.
- **Print hook (flow 2):** a "Request printing" item in the post's More menu, rendered only when `PrintQueueHook::available()` is true, which returns `false` constant until Phase 6. No table, no route now. **Phase 6 will need:** a print request with `document_type = worksheet` and NO reviewer step, source file = a COPY of a homework attachment (so withdrawing the post cannot break a queued job) or a direct upload, copies, `needed_by`, instructions, coordinator queue sorted by `needed_by`, status `submitted → printed`, teacher notice, download logging, and a policy with no parent or student ability. Printed worksheets are NOT posted to the portal unless the teacher also posts them.

### 8.6 File-upload design
- Allowed: `pdf, docx, xlsx, pptx, jpg, jpeg, png`. **Dropped from v1:** `zip, txt, csv, webp, and the legacy binary Office formats doc, xls, ppt` (macro and archive risks; teachers save as the modern format). Q11.
- Validation in the Form Request AND again in the Action (lesson: a request check alone is not enough): extension in the list, server-side MIME from file CONTENT (`finfo`, not the client header) in the matching list for that extension, size, count (5 per post), filename sanitised for display only; stored name = random uuid, no original name on disk.
- Limits proposed: 5 MB per file, 15 MB per post. v1 used 2 MB, possibly because of the host's PHP limits: I need `upload_max_filesize` and `post_max_size` from cPanel (Q12). The form states the limit before upload.
- Storage: `storage/app/private/homework/{year}/{post_uuid}/{uuid}.{ext}` on the `private` disk (a non-faked disk test is added, per the lessons file).
- **Virus scanning: none.** cPanel shared hosting has no scanner in our stack. Mitigation: no inline rendering, forced download, `nosniff`, restricted types, no executables, no archives, logging. This is stated in the PR and release notes, not hidden.

---

## 9. Tables (migration, model, factory, policy, tests, FKs, indexes)

All with `$fillable`, `casts()`, factory, policy (through `Gate::forUser` in Actions), audit ids only. Ids not text for year and term.

| Table | Columns (key ones) | FKs / indexes |
|---|---|---|
| `users` (alter) | `email` nullable, `login_phone` varchar(20) null, `last_login_at` null | unique `login_phone` |
| `portal_invites` | id, uuid, guardian_id, channel `email\|code`, email_snapshot null, phone_snapshot null, token_hash char(64), expires_at, attempts tinyint, used_at null, revoked_at null, created_by, created_at | FK guardian cascade; FK created_by nullOnDelete; unique token_hash; index (guardian_id, used_at, revoked_at), index expires_at |
| `framework_codes` | id, code, title, description null, subject_id null, is_active | unique code; FK subject nullOnDelete. **Seeded empty** until you confirm the list (Q10) |
| `schemes_of_work` | id, academic_year_id, term_id, class_id, subject_id, week_no, week_start null, week_end null, topic, objective, activities, resources, reflection, status, submitted_at, decided_by null, decided_at null, decision_note null, owner_id, created_by, updated_by, version, timestamps | unique (term_id, class_id, subject_id, week_no); FKs restrict on class, subject, term, year; index (class_id, subject_id), (status, term_id), (owner_id, status) |
| `lesson_plans` | id, scheme_week_id null, academic_year_id, term_id, class_id, subject_id, week_no, lesson_no, timing_minutes null, framework_ref null, activities_whole, activities_group, activities_individual, resources, evidence, differentiation, homework_extension, status, submitted_at, decided_by, decided_at, decision_note, owner_id, created_by, updated_by, version, timestamps | unique (term_id, class_id, subject_id, week_no, lesson_no); FK scheme_week nullOnDelete; same indexes |
| `lesson_plan_objectives` | id, lesson_plan_id, kind `objective\|success_criteria`, sort, text | FK cascade; index (lesson_plan_id, kind, sort) |
| `lesson_plan_framework_codes` | lesson_plan_id, framework_code_id | composite PK; FKs cascade / restrict |
| `homework_posts` | id, uuid, academic_year_id, term_id, class_id, subject_id, posted_by, kind, title, instructions, due_date null, status `active\|withdrawn`, withdrawn_by null, withdrawn_at null, withdraw_reason null, timestamps | unique uuid; FKs restrict; index (class_id, subject_id, status, due_date), (term_id), (posted_by) |
| `homework_attachments` | id, uuid, homework_post_id, stored_path, display_name, ext, mime, size_bytes, sha256, detached_at null, created_at | FK cascade; unique uuid; index post |
| `notices` (7b, if approved) | see 7b | FKs section, class; index (status, publish_at, expires_at) |

Counts: 9 new tables, 1 alter. No table for download logs: `AuditService` rows (`homework.downloaded`, ids only) are the log, as report-card downloads already do.

---

## 10. UI conformance (skill sections 17 to 20; flat cards, 1px border, `rounded-xl`, no shadow, near-white page, leading-icon buttons, pale `StatusPill`, `IconRowActions`, `ConfirmDialog`, sonner toasts, skeletons, real empty states)

| Screen | Shared components used | Skill rules that bind | New shared component needed (ask first) |
|---|---|---|---|
| Login (edit) | auth layout, `Field` | s6 forms, error under field, 3.3.8 paste | none |
| Activate page (guest) | auth layout, form fields, `ActionError` | s6, s10 | none |
| Staff "Portal access" card on guardian page | `StatCard`/card, `StatusPill`, `ConfirmDialog`, `Dialog` | s7 (code shown once in a Dialog, no nested dialogs), s17 | one-time-secret display (copy and print): small `components/secret-once.tsx`; ask |
| Portal access list | `PageHeader`, `StatCard` strip, `ListCard`, `QuickChips`, `DataTable` + `IconRowActions` | s17, s19, mobile cards below `md` | none |
| Portal layout | tokens only | s15, s16 (375 px, 44 px), s2 | `layouts/portal-layout.tsx`, `components/portal/{child-switcher,portal-tabs}` (portal only; ask) |
| Family overview | `ListCard`, `PersonAvatar`, `ProgressRing`, `StatusPill`, `EmptyState` | s17 (no invented numbers), s9 | none |
| Report cards tab | `ListCard`, `Button` (Download icon), `EmptyState` | s18 | none |
| Results tab | `ListCard`, `DataTable` (card view on phone), `EmptyState` | s5 numbers right aligned | none |
| Attendance tab | `StatCard`, `ProgressRing`, list, term select | s17 | none |
| Exams, Fees, Notices placeholders | `EmptyState` | s5 empty is not an error, no destructive colour | none |
| Settings (profile, password, 2FA, sessions) | settings layout (portal variant), `DataTable`/list, `ConfirmDialog` | s12-15 | portal variant of `layouts/settings/layout.tsx` (extend, do not copy) |
| Planning list + week view | `PageHeader`, `StatCard`, `ListCard`, `QuickChips`, `FilterBar`/`FilterPopover`, `DataTable`, `ViewToggle` | s17, s5 | week grid cell: reuse `StatusPill` in a table; none |
| Scheme editor, Lesson plan form | `FormPage layout="sections"`, `FormActions`, autosave pattern from the comments grids | s6 (dirty guard with `AlertDialog`, inline errors, sticky save) | none |
| Approvals, Missing plans | class-run-like page (s20 read-only variant), `ListCard`, `ConfirmDialog` with reason | s20, s7 | none |
| Homework list, form, detail | `ListCard`, `FormPage`, `StatusPill`, `IconRowActions`, withdraw `ConfirmDialog` | s6, s8, s11 (withdraw not delete) | `components/form/file-field.tsx` (accessible multi-file input with limits text, per-file remove, progress); ask, add to the shared `form/` folder |
| Portal homework tab | `ListCard`, `StatusPill` (Due today, Overdue, pale), download buttons | s18 | none |

Definition of done per screen: `npm run types`, `npm run lint`, prettier clean, `npm run build`; loading (skeleton), empty, error, success states exercised; 375 px; keyboard pass; a manual-check list for you in each PR (what to open, click, expected). If I need a rule the skill lacks (portal layout, one-time-secret pattern, file field) I add it to the skill in ONE commit and use it, never one-off styling.

---

## 11. Tests and mutation checks (every PR; Pest feature tests, Vitest for pure helpers)

Common to all: refusal case for each requirement; Actions re-check via `Gate::forUser`; transactions with locks; audit rows hold ids only and no password, token, code, phone, email, title or text (assertion on the audit payload).

| PR | Key tests | Mutation checks (change code, show red, restore from a copy of the file) |
|---|---|---|
| 7a-1 | login by email, by phone (four written forms), generic failure, dummy-hash path; invite email and code paths; single use; expiry; 5-attempt lock; snapshot mismatch after contact edit; duplicate guardian refused; staff-email collision refused; admin link to staff user; non-admin cannot; head cannot change a parent's login; no password in any response, audit, mail; parent-only sweep over every route; landing redirects; `Notifiable` null email | (1) remove the `used_at` check, (2) remove the snapshot compare, (3) lift the attempt cap, (4) widen the allow-list middleware to staff routes, (5) drop the guardian-contact-edit revoke. Each must fail a named test |
| 7a-2 | parent sees own children only; id of another family's child = 404 (never first child); card uuid of another family = 404; photo of another family = 404; results gate (Term 2 hidden until published); two parents two families; sibling in two sections; former guardian (row removed) sees nothing; left pupil hidden; fee hold hides | (1) bypass `ParentChildPolicy`, (2) read results outside `ParentResults` (coverage test goes red), (3) make bad id fall back to first child, (4) remove `no-store`, (5) widen photo route to staff policy |
| 7a-3 | attendance totals vs rows; notes never in the payload; term selector limited to own terms; no-register state; sessions list is own only; sign out others keeps current; exams/fees/notices empty states; no exam routes reachable | (1) include `note` in the query, (2) drop `user_id` filter in sessions, (3) remove the guardian join in attendance |
| 8a | all roles in section 3 by class, subject, section, band (lower-secondary deputy refused on IGCSE), foreign plan by id; state machine incl. self-approval refused, approve a non-submitted refused, reject needs note, reopen clears approval, edit approved refused, concurrent approve (second gets a conflict); KPI counts match rows; missing-plans query matches assignments; deputy.all_classes widens | (1) replace the band helper with `scopedSections()`, (2) drop the owner != actor check, (3) drop the status check, (4) drop the `lockForUpdate`, (5) let assistants write |
| 8b | upload: wrong MIME with right extension refused, right MIME with wrong extension refused, SVG renamed `.pdf` refused in the ACTION too, oversize, 6th file, filename traversal, stored name random; targets: core subject = whole class, optional subject = enrolled only, optional with no rows = nobody; parent of another class 404; withdrawn 404; every download audited with ids only; staff outside scope 403; non-faked `private` disk test; overdue is display only | (1) trust the client MIME, (2) drop the optional-subject filter, (3) serve withdrawn posts, (4) skip the audit row, (5) allow an extra extension |
| 7b | homework tab per child, sibling in other class, optional subjects, withdrawn gone, attachment download scope, due-date ordering, no exam document ever linked | same as 8b scope rules from the portal side |

PR bodies: R-table (per `plan-conformance`), UI conformance table, manual-check list, mutation table with results, CI + quality green on the FINAL sha, no merge by me.

---

## 12. Docs I would change (only after you approve)

- PRD 3 (Exam Reviewer row) and 4.5, design section 6, plan Phase 6: **worksheets that are printed skip the reviewer** and go straight to the print coordinator; exams keep the reviewer. PRD 4.6 and 4.10 get the three-flow wording.
- Design section 3 (planning, parent portal, login identity, `portal_invites`), section 7 (portal) and the "Open items" email-verification note; `docs/ui-redesign-status.md` (portal pages); skill (portal layout, one-time-secret, file field) if needed; 03-plan Phase 7 and 8 task lists; `docs/06-lessons.md` lines for any new mistake.

---

## 13. Not built now (explicit)

Planning export to Word/PDF; evidence-of-achievement links to marks (`assessment_objective_links`) and their feed into report comments; reminders and any notification (Phase 11); homework email or SMS to parents; student logins and homework submission by pupils; fees; messaging; signed expiring report links (4e); virus scanning; parents changing their own login identifier; import of v1 plans, schemes, homework or parent accounts.

**Phase 13 would need (listed, not done):** `schemes_of_work` and `lesson_plans` with text year/term mapped to ids, `created_by` mapped to users, statuses and notes, `framework_codes` and the pivot and objectives (after the code list is settled); `student_homework` rows mapped to posts with one attachment each and the files copied from `uploads/homework/` into the private disk (rows whose file is missing reported), `stream` dropped; `parent_accounts` NOT imported as accounts (no hashes): guardians exist already, staff invite after go-live; `parent_student_relations` only as a cross-check of `guardian_student`; `assessment_objective_links` dropped. Primary Apps Script: nothing to import.

---

## 14. Risks (parent data exposure first)

1. **Wrong child shown (IDOR).** Mitigation: `OwnChildren` + `ParentChildPolicy`, 404 on every miss, no first-child fallback, two-family tests by id and uuid, coverage test that bans direct reads.
2. **Wrong person activated (takeover).** Hash-only single-use tokens, snapshot compare, attempt cap, who-may-invite rules, collision refusals, contact edits never change a login, audit of every step.
3. **Staff menu or staff route reaching a parent.** Own layout (no menu data at all), default-deny allow-list middleware, route sweep.
4. **Marks leaking before publication.** Only `ParentResults` and `ParentReportCards`; coverage test; lists show no marks.
5. **Attendance notes and photos.** Notes never sent; photo through its own narrow policy.
6. **Homework files.** Private disk, random names, forced download, logged; risk accepted: no virus scanning (stated).
7. **Child linked to the wrong guardian** gives instant access. Warning, audit, and the link UI is unchanged for staff otherwise.
8. **Shared devices.** `no-store`, sessions screen, 120-minute session lifetime unchanged (Q14).
9. **Nullable email breaks an unseen code path.** Section 6 list plus `Model::shouldBeStrict` in tests; staff create and import tests keep email required.
10. **Release timing.** April depends on 7a only; 8 and 7b can slip without hurting it.
11. **Parallel sessions.** I use my own worktree (`phase78-plan`); the main folder is on `task/4e-dispatch` (paused). No `.env` copies, no shared-DB test runs, no `git switch` in the main folder.

---

## 15. Release notes for the real DB (when each PR ships; the owner runs them)

| PR | Migrations | Permission toggles | Cron / host |
|---|---|---|---|
| 7a-1 | `users` alter (email nullable, `login_phone`, `last_login_at`), `portal_invites` | none required; Q2: optionally grant `parents.manage` to `admission_officer` (a role-default change you approve) | mail config only if Q1 = yes; add a daily `portal:purge-invites` (expired for 30 days) to the scheduler; existing minute cron unchanged |
| 7a-2 / 7a-3 | none | none | none |
| 8a | `framework_codes`, `schemes_of_work`, `lesson_plans`, `lesson_plan_objectives`, `lesson_plan_framework_codes` | none (keys exist); verify heads hold `planning.manage` and deputies `manage_all` + `approve` in the real role table | none |
| 8b | `homework_posts`, `homework_attachments` | none | confirm `storage/app/private/homework` is writable and not web-served; raise PHP `upload_max_filesize` and `post_max_size` to match the limits |
| 7b | `notices` (if approved) | `notices.manage` (new) to admin and heads, deputies | none |

Before any of this reaches the real site, parents are activated by staff one family at a time; nothing is imported for parents.

---

## 16. Timing (one developer with Claude Code; includes tests, review loop and CI; working days)

| PR | Days |
|---|---|
| 7a-1 identity and activation | 3 |
| 7a-2 shell, cards, results, photo | 3 |
| 7a-3 attendance, settings, empty states | 2 |
| **7a total** | **8** |
| 8a-1 schemes | 3 |
| 8a-2 lesson plans and approval | 3.5 |
| 8a-3 heads' view | 2 |
| 8b homework and attachments | 4 |
| 7b homework tab | 1.5 |
| 7b notices (optional) | 2.5 |
| **Phases 7 and 8 total** | **about 24 to 26** |

---

## 17. Questions, with my recommendation

1. **Q1 Two transactional emails (invite link, password reset)?** Yes, only those two, no other mail in this phase. If no: everyone is activated by code and email parents have no self-service reset.
2. **Q2 Who activates 240 families?** Give `parents.manage` to the admission officer (they already hold `guardians.manage`). Otherwise only admin, heads and deputies can.
3. **Q3 Nullable `users.email` plus `login_phone`**, as in section 6. The alternative, a fake placeholder email, I advise against.
4. **Q4 Homeroom planning and homework:** own class, any subject, in primary and secondary (v1 rule). The marks rule (primary homeroom needs an assignment) would make a primary class teacher unable to plan subjects they teach.
5. **Q5 Assistant teachers and heads posting homework:** assistants no (design says no planning); heads may post and moderate in their sections. Deputies moderate (withdraw) in band only.
6. **Q6 Deputies:** they hold `manage_all` and `approve` but not `manage`. Recommend: they approve and view, and may edit others' plans only through "Reopen" with a note, never silently.
7. **Q7 Approving your own plan:** forbidden, another leader or an admin approves. A Head of Primary with only an admin above them is covered by the admin.
8. **Q8 Attendance notes:** hidden from parents (v1 showed them). Late counts as present on the card, but the portal shows "Late" separately.
9. **Q9 Notices:** build a simple notices feature in 7b? Recommend yes, last, after the homework tab, with `notices.manage`.
10. **Q10 Framework codes:** v1 seed has "Characterising" twice and no "Specialising". Give me the official Cambridge list (or confirm I may take it from the Cambridge document you point to). Table stays empty until then; plans work without codes.
11. **Q11 File types:** pdf, docx, xlsx, pptx, jpg, jpeg, png; drop zip, txt, csv, webp, doc, xls, ppt. OK?
12. **Q12 Host limits:** what are `upload_max_filesize` and `post_max_size` on the cPanel PHP 8.4? I propose 5 MB per file, 15 MB per post.
13. **Q13 Worksheets doc change** (section 12): confirm printed worksheets skip the reviewer and exams do not.
14. **Q14 Parent session length** stays 120 minutes of inactivity (phones), or longer for parents?
15. **Q15 Primary planning:** the Apps Script is silent. Should Early Years and Primary use the same scheme and lesson-plan fields as secondary (my default), or a lighter form?
16. **Q16 Parallel PRs:** one open at a time as stated. If you want 8a to start while 7a is in review, say so.

## 18. Not checked

No database command, no test, no build was run (planning only). Not verified at runtime: that `LoginRequest`, `PasswordResetLinkController` and Fortify routes behave as read; whether every current guest route set allows an `email`-less user in factories; the exact keys in `tests/Fixtures/route-abilities.php` (the sweep must be extended, I read only the helper); whether `DemoDataSeederTest` is cheap enough to reuse for a demo-role smoke test; whether `Student` has a uuid (it does not: `report_cards` do; I propose ids in portal URLs with ownership 404, uuids only for cards, posts and attachments); the real host's PHP limits and mail setup; Dompdf is still not needed here; the v1 repo may lag production (planning or homework behaviour on the live site was not seen); the primary Apps Script was not read in full, only searched by keyword in the planning and portal sense; the Cambridge framework code list was not verified.
