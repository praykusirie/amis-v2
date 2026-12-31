# AMIS v2 – Implementation Plan

Status: DRAFT. Phase 0 and 1 are broken into tasks. Each later phase gets its own detailed task list
(written with plan mode / the writing-plans skill) when it starts, so the plan stays accurate.

Rules for working through this plan with Claude Code:
- One task per session. Start with `/clear`, name the task ("Do task 1.3 in docs/03-plan.md").
- Use plan mode for any task touching more than one file. Approve the plan before code.
- A task is done only when its tests pass locally AND its GitHub Actions runs are green; then tick it here.

Estimates assume one developer working with Claude Code, full time. Total: about 26–32 weeks.
Go-live date: to agree after Phase 2, when real speed is known. Recommended: start of a term.

## Phase 0 – Foundation (1 week)
- [x] 0.1 Create the app: Laravel 12 React starter kit (Inertia, React, TS, shadcn/ui, Tailwind). Commit.
- [x] 0.2 Copy this kit (CLAUDE.md, docs/, .claude/) into the repo. Commit.
- [x] 0.3 Configure MariaDB connection in `.env` (local DB `amis_v2`, own DB user). Run migrations.
- [x] 0.4 Install dev tools: Pest, Larastan (level 6+), Laravel Pint, Laravel Boost (`boost:install`), Laravel Debugbar (dev only).
- [x] 0.5 GitHub repo (private) + Actions workflow: Pint check, Larastan, Pest, `composer audit`, ESLint, `tsc`, `npm run build`.
- [x] 0.6 Set `Model::shouldBeStrict()` in local/testing; queue/cache/session drivers = database.
- [x] 0.7a Security baseline (headers, rate limits, remove registration) — merged.
- [x] 0.7b Security baseline (app:create-admin, clean seeder, password strength).
- [x] 0.7c Security baseline (2FA with laravel/fortify).
- [x] 0.7 Security baseline: security-headers middleware, rate limits on auth routes, 2FA enabled, no default users (artisan `app:create-admin`).
- [x] 0.8 App shell: layout, sidebar by role, school branding tokens, light/dark mode.
- [x] 0.9 Dev tooling: playwright-cli v0.1.25 (global, pinned), localhost-only URL guard with 22-case test suite, design-skills scaffold and skill registry.
Exit: CI green on an empty app; login with 2FA works; `php artisan test` passes.

## Phase 1 – School structure and people (2 weeks)
- [x] 1.1 Module skeleton convention (`app/Modules/Core`) and the `new-module` skill verified on it.
- [x] 2.1 spatie/laravel-permission with section scoping; seed roles and default permissions (keep v1 keys). — roles before admin pages (decided 2026-12-02)
- [x] 1.2 Sections, year groups, classes, academic years, terms: migrations, models, factories, policies, CRUD pages, tests.
- [x] 1.3 Staff profiles and users admin (create, deactivate, reset password, force 2FA for admins).
- [x] 1.4 Students + enrollments (one class per year, history kept) with search and filters.
- [x] 1.5 Guardians: link parent users to many students; sibling matching by email/phone.
- [x] 1.6 Subjects, teacher assignments, class staff (homeroom/assistant), student subjects.
- [x] 1.7a CSV/XLSX import for students (queued, with error report) — PR #40.
- [x] 1.7b CSV/XLSX import for staff and teaching load (queued, Validate → Commit pattern) — PR #42.
Exit: an admin can set up a full year for all sections; permission tests pass.

## Phase 2 – Roles and permissions (1 week)
- [x] 2.2 Role-level permission toggles plus per-user grant and revoke UI (like v1 Users screen), for all 14 roles.
- [x] 2.3 Permission-matrix test (every role × ability).
- [x] UI-1 shared UI components (toasts, DataTable, ConfirmDialog), staff, subjects and import screens, student subjects card.
- [x] UI-1b list and overview pages on the shared components (11 pages: academic years, classes, sections, year groups, students, withdrawal requests, class staff, optional subjects, teacher assignments).
- [x] UI-1c forms and remaining old pages on shared form components (core, people, settings, import uploads, auth colours, dashboard, error page).
- [x] UI-1d student profile (four URL tabs) and academic-year detail pages on shared components.
- [x] Withdrawal request scoping: section-scoped list and approve/reject, heads and deputies may approve, own-request block, students.leave.approve sensitive.
- [x] UI-2 permissions screens redesign (master-detail role page, per-person panel, permission descriptions) and "Withdrawal request" wording.
Exit: matrix test green; a deputy cannot see other sections.

**Open item (task 1.6):** `reports.generate` via the `homeroom_teacher`/`assistant_teacher` role must be
limited to primary/early-years classes; a direct per-user grant allows secondary. Enforcement requires
class data (task 1.6). Until then it is not enforced; note it in the Phase 4 report-card task.

## Phase 3 – Assessment engine and marks entry (3 weeks)
Schemes, components, grade scales; numeric weighted, numeric primary, CPA ratings, Skill-3/4,
Cambridge scales; entry windows and requests; spreadsheet-style marks grid with autosave; comment rules.
Exit: secondary finals match v1 calculations on a sample; primary matches the Apps Script results.

- [x] 3.1 Grade and rating scales, versioned schemes and components, term links, admin pages, seeds (PR #65).
- [x] 3.2 CalculationService, golden fixtures, score and snapshot tables, snapshot read path (PR #67).
- [x] 3.3 Entry windows, term lifecycle, edit-window expiry fix (PR #68).
- [x] 3.3a Automatic scheme per year group (defaults, links made for each term) (PR #69).
- [x] CPA versus skills scheme links restricted by section (delivered with 3.3a).
- [x] 3.4 Secondary marks grid, autosave, per-cell compare-and-swap, access matrix.
- [x] 3.5 Primary numeric, absences, CPA and Skill-3/4 entry (3.5a PR #73, 3.5b PR #75, 3.5c skill ratings).
- [x] 3.6 Comment rules, report-comment data model only (PR #89). Follow-ups: 3.6b rules admin screen, rules and remarks import slice (one must exist before Phase 4).
- [ ] 3.7 Marks import (the Results and All Results screens moved into Reports, task 3.9).
- [x] 3.8 Release, freeze job, corrections, parent read.
  - [x] 3.8a Release record per level term and section, release screen, rules, audit, withdraw, guard on ratings and comments. (PR #97)
  - [x] 3.8b Freeze job and `WriteSnapshotsAction` (the one snapshot writer). (PR #98)
  - [x] 3.8c Corrections after release (new snapshot version with a reason). (PR #99)
  - [x] 3.8d Parent read layer (released, linked, not withdrawn, latest version). (PR #101)
- [x] 3.9 Reports module R1: report engine, five reports (term results, marks sheet, assessment absences, student list, teaching assignments), CSV/XLSX/PDF export, My exports.

## Phase 4 – Report cards and dispatch (3 weeks)
Templates per section; queued PDF generation and class zips; homeroom comment required; approval;
publish; email/SMS dispatch with logs and retries; signed parent download links.

- [x] 4a Comment screens: rules admin screen (3.6b), class and subject comment grids, read-only auto-suggest.
- [x] chore suite-speed: memory limit in phpunit.xml and the hook, v1 fixture built once per process (suite 892 s to 780 s). (PR #103)
  - The 900 s pre-push limit (hook timeout 930 s) stays as a ceiling and is not to be raised without asking. The revisit note is satisfied by the chore below: the hook now runs only the related tests (suite was 852 s on a quiet PC).
- [ ] chore prepush-related-tests: the pre-push hook runs the core set plus the tests of the changed modules (`.claude/hooks/lib/select-tests.mjs`, pure and table-tested); for shared code, an unknown path, Core or more than 3 modules it runs the core set plus changed tests only (`core+changed`, the full suite runs in CI); `PREPUSH_FULL=1` or `--full` forces the full local suite; the hook now also covers `PowerShell` and `mcp__fastsh__*` shells. CI still runs everything.
- [ ] chore branch-guard: a git pre-commit hook (.githooks/pre-commit, install with git config core.hooksPath .githooks) refuses commits on master or main.
- [x] 4a2 Import v1 `comment_rules` (rules only, run by the owner). (PR #104)
- [ ] 4b Templates (5 layouts: ey_skill3, ey_skill4, primary_y1_2, primary_y3_6, secondary), assets, single-card PDF; the Dompdf timing test came first (0.36 s a card).
  - [x] 4b1 Layout rows (`report_templates`), `settings` (head names, motto), `report_assets` (logos, stamp, signatures), upload screen, `reports.templates.manage`, `ext-gd` requirement.
  - [x] 4b2 Render action and job, `report_cards` (versions, `data_hash`), staff preview page for the five layouts.
- [x] 4c Class generation job, zips, progress screen. (PR #119)
- [x] 4d Approval, publish, card lock (replaces `ReleaseGuard`), `ParentResults::visibleTermIds`, `ParentReportCards`.
- [ ] 4e Email dispatch, failed list, signed expiring links.
- [ ] 4f Import held remarks (after Term 2).
- [ ] chore guard-fastsh: `guard.mjs` applies its Bash rules to `PowerShell` and every `mcp__fastsh__*` tool (all string values of the input, recursively), plus a real-database deny (amis_v2_real, amis_legacy, --env=real); matcher widened; 318 table-driven checks over seven input shapes.

## Phase 5 – Attendance (1 week)
Reception dashboard with day/week/month views. All-classes snapshot per date: students, present,
absent, late, excused, not recorded, % present, recorded by, updated at. Per-class register as
saved by homeroom or assistant teachers. Per-student history. Alerts for unrecorded classes and
consecutive absences. Export. Clearing limited to today. Term totals feeding reports.

- [x] 5.1 Attendance data model and class register (`daily_attendance`, `school_closures`): record by homeroom, assistant or admin; view-only for heads, deputies and reception; today-only clearing; admin correction with a reason; closures; audit counts only.
- [x] 5.1b Heads (own sections) and deputies (own band) record attendance (owner decision 2026-12-22); any day may be cleared by whoever may record the class and is kept in a 90-day Trash (`daily_attendance_trash`) with restore and a daily purge command.
- [x] 5.2 Reception dashboard (day, week, month), all-classes snapshot, per-student history, alerts for unrecorded classes and consecutive absences.
- [x] 5.3 Term totals (`report_attendance`) with sync, manual edit and term lock, feeding report cards (read path in 02-design), and the three attendance exports (PR #96).

## Phase 6 – Exams and worksheet printing (1.5 weeks)
Rebuild from the v1 database: examination_windows; submissions (including printing_instructions,
print_batch, copies_printed, print_count); excuse requests. Additions: document_type (exam|worksheet),
needed_by date. Good resubmission flow: rejected → resubmit as new row with revision_of.
Print queue sorted by needed_by; batch; adjust copies; mark printed with copies. Download logging.
Plan and owner decisions: docs/phase-6-plan.md.

- [x] 6a Submission windows, exam submission, download and download log.
- [ ] 6b Review, resubmission, excuse requests.
- [ ] 6c Worksheet upload, print queue, batches, mark printed and reprint, coordinator home.
- [ ] 6d Homework "Request printing", teacher and reviewer home cards.

## Phase 7 – Parent portal (1.5 weeks)
Child switcher, reports, attendance, homework, exam timetable, notices; mobile first.

## Phase 8 – Planning and homework (2 weeks)
Schemes of work, lesson plans with approval and framework codes, homework with files.

## Phase 9 – Admissions and SIS (2 weeks)
Admissions register and history, approve/enroll, health, SEN, discipline, financial clearance.

## Phase 10 – Finance (2.5 weeks)
Section and class lists with fee balances and drill-down. Server-side search, filters, pagination,
export. Overdue ageing and defaulters list. Family statement. Void with reason, audited.
Report-card hold with reason and auto-release on payment. Fee structures per class, stage or all.
Tuition split 50/35/15, other fees 100% Term 1 (stored as data, not code). SMS reminders.

## Phase 11 – Messaging (1 week)
SMS centre (RodSMS), contacts, departments, logs; email templates; WhatsApp if a provider is chosen.

## Phase 12 – Administration (1.5 weeks)
Audit log viewer, recycle bin (restore/purge), year rollover wizard, stream transfer, branding, signatures.

## Phase 13 – Data migration (2 weeks)
`legacy:import-v1` and `legacy:import-primary`, reconciliation reports, file copy, dry-run mode.

v1 permission import strategy:
- v1 stores grants only (additive). Import grants that exceed v2 role defaults.
- List conflicts for review before importing: deputy holding trash.purge; receptionist holding
  delete, SIS, stream_transfer or examinations.print (never auto-convert to print_coordinator).
- List deputies who reviewed exams as exam_reviewer candidates.
- CPA teachers become subject_teacher.

## Phase 14 – Hardening and go-live (2–3 weeks)
Security review (OWASP checklist), performance pass, accessibility pass, backups and restore test,
staging UAT with teachers, parallel run, final import, domain switch, monitoring.
- [ ] Upgrade openspout to 5.x with PHP 8.4 on dev and server, retest imports, the Term 1 importer and exports, then remove the `composer.json` audit ignore for GHSA-84qc-g7hh-cwgg (review by 2027-02-01).
TODO (from 0.7a): extend Content-Security-Policy with a strict `script-src` directive (requires
inventory of all inline scripts and CDN origins; deferred until the UI is stable).
