# Plan: DemoDataSeeder (fake school for the test site and local amis_v2)

Branch `task/demo-data-seeder` (from origin/master 3f04740). Nothing built yet. No tests or database commands run.

## 1. Where the brief and the code differ

| # | Finding | What the plan does |
|---|---|---|
| 1 | The deploy installs with `--no-dev`, so Faker (and the factories that use it) do not exist on the test site. | No `fake()` or factories in the seeder. Fixed invented name lists, values picked by index. Same school every run. Factories stay in tests. |
| 2 | The deploy caches config, so `env()` returns null inside a seeder there. | New `config/demo.php` reads `DEMO_USER_PASSWORD`; key added empty to `.env.example`. |
| 3 | `YearGroupSeeder` has no 8C or 9C (only the legacy importer creates them). | Seeder creates them with `StoreClassAction`. |
| 4 | New students get `starts_on = today`, after Term 1 ended, so Term 1 registers and totals would refuse them. | Run student creation with the app clock set to 2026-08-03. |
| 5 | "ICT = Computing" is the primary rule only. In IGCSE the owner's rule is ICT = Computer Science. | No "ICT" subject in IGCSE. See question 1. |
| 6 | The code does not say which secondary subject belongs to which stage, nor which are optional (the importer decides from data plus a signature). Only rule in code: lower secondary is never optional. | Proposed table in section 3. |
| 7 | **Bug on master:** `settings/profile.tsx:135` calls route `staff.photo.show`; the route is `staff.photo`. Any staff member with a photo should get a broken profile page (read from code, not run). | One-line fix plus a test, in this PR (question 3). |
| 8 | Approval, publish and parent screens are only in open PR #135 (CI green, not merged). | Seeder does not depend on it. Those checklist items wait for the merge. |
| 9 | No exam module and no in-app notifications exist. | Left out. |
| 10 | Your text mentions "20 minimum scenarios below", but the paste has only the bracketed list. | I used that list (section 4). Send the 20 if they exist. |

## 2. v1 check

| Real structure | Source | Demo mirrors it by |
|---|---|---|
| Subjects are global in v1, per section in v2 | v1 schema `subjects`; `V1SubjectsStep` | one v2 subject per section and name |
| Elective stages are IGCSE and A-Level only | v1 `includes/homework.php:159` | optional flags only there |
| ICT / Computer Science naming | v1 `includes/teaching_load.php:25`; Apps Script `10_Remark.js:255`; `SubjectAlias`, `PrimaryProbe` | point 5 above |
| Student: admission no, DOB, gender M/F, house, parent contacts, photo | v1 schema `students` | same fields filled |
| Assignments are teacher × class × subject × year | v1 schema `teacher_assignments` | `AssignTeacherAction` |
| Primary subjects, CPA criteria, scales, schemes, templates | v2 seeders (built from v1 and report cards) | reused unchanged |

I searched the v1 PHP and Apps Script only for subject, elective and house references; I did not review their screens. I did not open the school Drive report templates (v2 `ReportingSeeder` is used). No data file was opened.

## 3. Subjects (approved)

Primary (already seeded): Mathematics, English, Science, French, Computing, Global Perspectives, Swahili (numeric); Music (Years 3-6), Art, PE (CPA). Early Years has skills, no subjects.

| Stage | Core (everyone) | Optional |
|---|---|---|
| Lower secondary (14) | English, Mathematics, Science, ICT, History, Geography, Humanities, Swahili, French, Art, Music, Sports Science, Religious Studies, Global Perspective | none (code rule) |
| IGCSE (22) | English, Mathematics | Extended Mathematics, Core Mathematics, Biology, Chemistry, Physics, Computer Science, History, Geography, Accounting, Business Studies, Economics, Sociology, Art, Music, Religious Studies, Sports Science, Swahili, French, Global Perspective, TNT |
| A-Level (16) | none | English, Mathematics, Pure Mathematics, Statistics, Biology, Chemistry, Physics, Computer Science, History, Geography, Accounting, Business Studies, Economics, Sociology, Art, TNT |

IGCSE pupils take 6 options, A-Level pupils 3. Total subject rows: 62 (10 existing + 52 new).

Sections of each subject (Year 7A to 9C, including 8C and 9C, follow Lower Secondary):

| Subject | Sections |
|---|---|
| Mathematics | Primary, Lower Secondary, IGCSE, A-Level (optional) |
| English | Primary, Lower Secondary, IGCSE, A-Level (optional) |
| Science | Primary, Lower Secondary |
| French | Primary, Lower Secondary, IGCSE (optional) |
| Computing | Primary |
| Global Perspectives | Primary |
| Swahili | Primary, Lower Secondary, IGCSE (optional) |
| Music | Primary (CPA, Years 3-6), Lower Secondary, IGCSE (optional) |
| Art | Primary (CPA), Lower Secondary, IGCSE (optional), A-Level (optional) |
| PE | Primary (CPA) |
| ICT | Lower Secondary |
| History | Lower Secondary, IGCSE (optional), A-Level (optional) |
| Geography | Lower Secondary, IGCSE (optional), A-Level (optional) |
| Humanities | Lower Secondary |
| Sports Science | Lower Secondary, IGCSE (optional) |
| Religious Studies | Lower Secondary, IGCSE (optional) |
| Global Perspective | Lower Secondary, IGCSE (optional) |
| Extended Mathematics | IGCSE (optional) |
| Core Mathematics | IGCSE (optional) |
| Biology | IGCSE (optional), A-Level (optional) |
| Chemistry | IGCSE (optional), A-Level (optional) |
| Physics | IGCSE (optional), A-Level (optional) |
| Computer Science | IGCSE (optional), A-Level (optional) |
| Accounting | IGCSE (optional), A-Level (optional) |
| Business Studies | IGCSE (optional), A-Level (optional) |
| Economics | IGCSE (optional), A-Level (optional) |
| Sociology | IGCSE (optional), A-Level (optional) |
| TNT | IGCSE (optional), A-Level (optional) |
| Pure Mathematics | A-Level (optional) |
| Statistics | A-Level (optional) |

## 4. Counts

### Classes and pupils (350)

| Section | Class (pupils) | Total |
|---|---|---|
| Early Years | Nursery 10, Junior 11, Senior A 12, Senior B 9 | 42 |
| Primary | 1A 12, 1B 10, 2A 11, 2B 9, 3A 12, 3B 10, 3C 8, **4A 40**, 4B 11, 5A 11, 5B 10, 6A 12, 6B 10, **6C 0 (new, empty)** | 166 |
| Lower secondary | 7A 12, 7B 11, 8A 12, 8B 10, 8C 8, 9A 12, 9B 11, **9C 1** | 77 |
| IGCSE | 10A 12, 10B 11, 11A 12, 11B 10 | 45 |
| A-Level | 12 (11), 13 (9) | 20 |

Year 8C has no homeroom teacher. Year 2B has no assistant.

### Rows

| Table | Rows |
|---|---|
| classes | 32 (29 seeded + 8C, 9C, 6C) |
| subjects | 62 |
| users | 295: 55 staff (54 active + 1 deactivated, including demo admin), 240 parents |
| staff_profiles | 55 |
| students / student_enrollments | 350 / 351 (one class move) |
| guardians / guardian_student | 250 / 466 (10 guardians without a login) |
| class_staff | 62 (31 homeroom, 31 assistant) |
| teacher_assignments | 368 |
| student_subjects | 330 |
| school_closures | 4 (mid-term 12-16 Oct, 9 Dec, 24-25 Dec, one upcoming in Jan) |
| daily_attendance | 31,840 (91 Term 1 school days × 350), less one cleared register |
| daily_attendance_trash | 1 |
| report_attendance (Term 1) | 350 |
| numeric_scores Term 1 | 10,976 (about 15 of them absences) |
| numeric_scores Term 2 | 2,942 (13,918 in both terms, measured) |
| cpa_ratings | Term 1 1,368; Term 2 432 |
| skill_ratings | Term 1 936; Term 2 about 100 |
| report_comments | Term 1 350; Term 2 76 |
| subject_comments | Term 1 1,498; Term 2 168 |
| result_releases / result_snapshots | 5 / 2,650: 2,649 pupil and subject pairs (11 of 2,660 hold an "absent" mark and have no result) plus 1 correction version |
| result_corrections | 1 |
| report_card_terms | 5 (Term 2, closed) |
| student_leave_requests | 4 (2 pending, 1 approved = the left pupil, 1 rejected) |
| saved_views | 4 |
| report_assets | 4 synthetic (logo, stamp, 2 head signatures) plus head names in settings |
| photos (files) | students 298 (85%), staff 44 (80%) |

Role, section, permission and audit row counts are reported from the real run, not promised here.

### Staff

9 non-teachers: admin, head of primary, head of secondary, deputy lower secondary (also exam_reviewer), deputy upper secondary, primary print coordinator, secondary print coordinator, admission officer, accountant. Plus 45 active teachers and 1 deactivated. super_admin is not touched. Emails: `demo.<role>@example.test`, `demo.teacher01..45@`, `demo.parent001..240@`. Names: "Demo Teacher 01".

### Fake data rules

- Pupils and guardians: invented first names, every surname starts with "Demo". Admission numbers `DEMO-0001` upward.
- Phones: `+255000000001` upward (the app's format, not a reachable number).
- Photos: GD-drawn initials on 4 colours, saved under `student-photos/` and `staff-photos/` on the private disk. Filename is a 40-character hash of the demo key, so a re-seed after a wipe overwrites instead of piling up. Never in git.

### Scenarios

| Scenario | Data | Tests |
|---|---|---|
| Large class | 4A, 40 pupils, Term 2 complete | 4c second chunk, approve time budget, paging |
| One pupil / empty class | 9C / 6C | layouts, empty states |
| No homeroom / no assistant | 8C / 2B | warnings, class screens |
| Left, moved, long name | one each | filters, registers, card layout |
| Families | 20 with 3 children, 120 with 2, 50 with 1; some span Primary and Secondary; one with two in one class; 60 with a second parent | guardian matching, parent page |
| Teacher mix | homeroom only, subject only, assistant only, early years, primary, lower sec, IGCSE, A-Level, 2 CPA teachers, one with no assignments, one deactivated | role scope, empty states |
| Permission edits | 2 per-user grants (secondary `reports.generate`), 1 revoke | permissions screens |
| Term 1 archive | complete, released | released results, corrections, history, exports, report cards |
| Term 2 complete | 4A, 1A, 7A, 10A: every component (the demo head of primary enters 4A and 1A, being exempt from the period lock) and class comments | generate, approve after release |
| Term 2 partial | 5A (5 cells missing), 2A, 8A, 11A, 12 | missing counts, entry |
| Term 2 empty | all other classes | first-time entry |

### Photos on screens

Today only the **student profile header** shows a student photo, and the own-profile settings page shows a staff photo (bug above). Student list, class details, search, student-subjects, staff list, staff profile and the parent page (#135) show initials or nothing; report cards print no photo. I suggest a separate follow-up for list and profile avatars, not this PR.

## 5. Build

### Files

- `database/seeders/DemoDataSeeder.php` and `database/seeders/Demo/` (guard, school definition as plain PHP data, avatar drawing, one class per phase)
- `app/Console/Commands/DemoSeedCommand.php` (`php artisan demo:seed`)
- `config/demo.php`, `.env.example`
- `resources/js/pages/settings/profile.tsx` (one line)
- `tests/Feature/DemoDataSeederTest.php`
- No deploy files, no new packages.

### Order (forced by the term rules)

1. Guard, then `DatabaseSeeder` reference data.
2. Demo admin (created directly: the first actor has no one to create them).
3. Classes, subjects, staff, students, guardians, assignments, optional subjects.
4. While Term 1 is current: marks, absences, CPA, skills, comments, closures, attendance, one cleared register, term totals.
5. `SwitchCurrentTermAction` for primary and secondary, then release all 5 sections (queue forced to `sync` for this run).
6. One correction, leave requests, the class move.
7. Term 2: primary assessment period set to mid-term (monthly and mid-term open, end-term locked), partial data, card gate closed.

### Actions reused

`StoreClass/StoreSubject`, `CreateStaff` (no email), `AssignRole`, `AssignSection`, `GrantPermission`, `RevokePermission`, `DeactivateUser`, `StoreStudent`, `MoveStudent`, `SubmitLeaveRequest`, `ApproveLeaveRequest`, `RejectLeaveRequest`, `StoreGuardian`, `LinkGuardian`, `AssignClassStaff`, `AssignTeacher`, `AssignStudentSubject`, `SaveMarks`, `SetAbsence`, `SaveCpaRatings`, `SaveSkillRatings`, `SaveReportComments`, `SaveSubjectComments`, `StoreClosure`, `SaveRegister`/`ClearRegister`, `SyncTermTotals`, `SetAssessmentPeriod`, `SwitchCurrentTerm`, `ReleaseSectionResults`, `CorrectResult`, `SetReportCardTerm`, `SaveReportSettings`, `StoreReportAsset`; `AuditService`. No factories.

### Written directly, and why

| What | Why |
|---|---|
| Demo admin and its role | no actor exists yet; audited |
| Demo passwords (one hash, reused) | no action sets a password; hashing 295 times is slow |
| Parent users and `guardians.user_id` | no action creates parent logins |
| `photo_path` and files | the logic lives in controllers that need an upload |
| `saved_views` | logic lives in the controller |
| **Term 1 marks (10,976) and registers (31,840), in chunks, one audit event per chunk** | per-row actions risk the 5-minute limit on shared hosting; same pattern as the legacy importer. Snapshots are still made by the real release job. (question 2) The direct path also creates the Term 1 numeric scheme links and locks them with the same `lockLink` the save action uses, so a later scheme version cannot move them. |

### Guards, in this order

1. `APP_ENV` must be local, staging or testing.
2. The connected database (`select database()`) must not end in `amis_v2_real` or `amis_legacy` (covers cPanel's account prefix). The first output line prints the name.
3. The password must exist and have at least 12 characters.
4. If the demo admin exists: print "already seeded" and exit successfully. Nothing else is checked or changed.
5. Refuses if any student without the `DEMO-` prefix exists (catches a real database under another name).
6. After the reference seeders (so an empty database passes): the current term of both levels must be Term 1 of 2026-2027.

Output is counts only.

### Idempotency and removal

The whole run is one database transaction: it finishes completely or leaves nothing (written photo files are deleted on failure). A second run stops at guard 4, so your edits and the deliberate gaps survive. The freeze jobs run inside the transaction (`after_commit` is false in `config/queue.php`). The seeder checks that the Term 2 scheme links exist after the term switch, because that step swallows its own errors. No purge command: wipe the test site with `.wipe-pending`; locally only you can wipe.

### Term 2 and attendance

- **Attendance:** future days are refused, so Term 2 registers cannot exist before **4 January 2027**. Term 1 gives full history, totals and exports; from 4 January you take registers live. Option, if you want it now: you move Term 2's start date to 16 December in the term screen. The seeder does not do it.
- **Approve, publish, parent page (needs #135):** quickest on Term 1, which is already released: open report cards for Term 1 for one section, generate, approve, publish.
- **The full Term 2 cycle:** test entry first; then close one level, release a section, open cards, generate, approve, publish. The other level stays open for entry. Comments must be complete before closing, or an edit window is needed.

### Speed

Measured: 136 s for the full profile on the development PC with SQLite. MariaDB and cPanel are unmeasured; the slow parts are the release freeze, about 4,000 rating and comment saves, and about 2,900 Term 2 marks through the real actions.

## 6. Tests

The full seed is too slow for the suite (already about 800 s against a 900 s ceiling), so the seeder takes a `small` profile in tests (same structure, 2 pupils per class, 5 school days), seeded once per process. Full counts and name rules are checked on the school definition without a database.

1. Refuses on `amis_v2_real`, `amis_legacy`, a prefixed form, production env, a missing or short password, a non-demo student.
2. Second run changes no row count and no `updated_at`.
3. Counts match the definition; every surname starts "Demo"; every email ends `@example.test`; phones match the fake range.
4. Each demo role signs in and gets the expected allow and deny (primary head cannot see secondary, deputy band limits, teacher sees only own classes).
5. A parent sees only their own children.
6. The seeder folder contains no `fake(` or `factory(`.
7. Password never appears in output.
8. Profile page renders for staff with a photo.

**Mutation checks** (each must turn a test red): remove each guard condition; remove the password length check; remove the already-seeded exit; link a parent to one extra child; give the primary head a secondary section.

## 7. Risks

- Run time on cPanel is unknown until the first real run.
- One large transaction holds locks for the whole run; nobody should use the site meanwhile.
- Term 1 rows written directly will not follow a later change to the save actions' rules.
- Local `amis_v2` may already hold test students; the guard then refuses until you wipe it.
- Photo files stay on disk after a database wipe (they are overwritten by the next seed).

## 8. Follow-up PR for the test site (not in this PR)

Add a `.demo-pending` job to `deploy/post-deploy.sh` after `seed` and `wipe`: it caches config, runs `php artisan demo:seed`, logs the counts, and leaves `.demo-failed` on error. You first add `DEMO_USER_PASSWORD` to the server's `.env`, then create the file. The runbook gets those two steps.

## 9. Decisions (approved 2026-12-29)

1. Subject table accepted: ICT in Lower Secondary only, Computer Science in IGCSE and A-Level; 8C and 9C follow Lower Secondary.
2. Term 1 marks and registers are written in batches, with an end-of-run check: CalculationService on a sample equals the frozen snapshots, and release came from the real job.
3. The profile photo route is fixed in its own commit with its own test.
4. The guard on non-DEMO pupils stays strict.
5. No `.env` in this worktree: CI runs the tests; the owner runs the seed on `amis_v2` and sends the counts.
6. The scenario table in section 4 is the scenario list.
