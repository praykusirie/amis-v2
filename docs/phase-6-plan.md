# Phase 6: exams and worksheet printing (APPROVED 2026-12-31, with owner corrections)

## Working rules
- Folder: AMIS v2 worktree `phase78-plan` (has .env.testing; never open it). One task branch at a time; never switch during a push or test run.
- Start 6a only after PR #179 is in origin/master. One PR open at a time: 6a, 6b, 6c, 6d.
- Go-live readiness has priority: when the owner posts the migrate:status list and says "readiness", finish the current Phase 6 PR, then switch.
- Fake DBs only, no .env copies, no real data, no new package, no merge, pre-push hook ON.
- Each PR body: UI conformance table, manual-check list, mutation table, release notes (migrations, settings keys, role toggles on the real database), not-checked list. Send PR link, final sha, ci/quality results.

## Three flows (keep separate in screens and tests)
1. Teacher sends a worksheet or homework sheet to the print queue: no reviewer.
2. Homework and worksheets shown to parents in the portal: already built, do not touch.
3. Exam: submit, exam reviewer approves, print queue.

## Rules
- Submit (exams and worksheets): `examinations.submit` AND a current-year TeacherAssignment for that class and subject. Same for every teaching role, assistants included (no special case). Admin/super_admin may too. No role-default change for assistants. Tests: permission without assignment = 403; assistant with assignment succeeds.
- Heads submit only with an assignment. Anyone who may edit a homework post may request its printing.
- Review: `head_of_primary` gets `examinations.review` by default (seeder + migration that grants only if the role exists and was not customised), own sections. Head of secondary and deputies only with `exam_reviewer`. Scope = reviewer's own assigned sections. Admin/super_admin review all. Never your own paper, super_admin included (checked in the Action).
- Windows: opened, edited, closed by head_of_primary (Early Years, Primary), head_of_secondary (Lower Secondary, IGCSE, A-Level), deputies inside their band (reuse the Planning scope logic: PlanningAccess / MarkAccess::DEPUTY_BANDS), admin and super_admin (all). Another section's window = 404. New permission `examinations.windows.manage` in the seeder for those roles (real-DB toggle in PR body).
- Admin/super_admin may review, print and download every paper.
- Print coordinators: scope = their assigned sections. Primary coordinator gets primary only (a secondary job = 404, view and download). The owner also gives the secondary coordinator the primary sections, so they see all; no special case, no claim or reroute step. PR 6c body says how to assign the sections.
- Mark printed is first-wins inside the row lock; the loser sees "Printed by <name>" and is refused; print_count +1 once.
- Print coordinators opening an approved paper see title, class, subject, copies, needed_by and printing instructions, never the reviewer's comment (owner, 2026-12-31; 6c, with a test).
- Reprint: confirmed action, stays printed, print_count +1.
- Worksheet status: `approved`, no reviewer, no approval time, label "Waiting to print".
- Late: after close, refused unless an approved excuse exists. Excuses decided by a reviewer of that section or an admin; used once; an unused approval expires when its window's academic year is no longer current (owner, 2026-12-31). A past year's window takes no paper.
- Resubmit a rejected paper after close: allowed if the first paper of the chain was submitted while the window was open.
- No withdraw or replace.
- Files: exams PDF only; worksheets PDF, .docx, images; 10 MB each. Types and size are settings keys with these defaults. Reuse the homework AttachmentChecker (finfo MIME, macro-free Office check).
- Copies 1 to 400 (settings key). Teacher may change until a reviewer decides; after that only `examinations.edit_copies`. copies_printed may differ from required; show both.
- needed_by required, never blocks; "Past needed-by date" chip.
- Batch id generated. No automatic file deletion.
- Download log shown to admin only, on the paper page.
- Parent "Exam timetable" tab untouched.
- Homework print request: same file may be requested again, with a warning if one is waiting. The job holds its own COPY on the private disk (random name); withdrawing or deleting the post never changes it (test).

## Requirements
- R1 Windows per term and section (title, opens, closes, open/closed), managed as above.
- R2 Countdown to closes_at, Africa/Dar_es_Salaam, server text in a StatCard.
- R3 Exam submit: window, class, subject, title, PDF, copies, instructions, needed_by.
- R4 Assignment-based submit scope.
- R5 Window re-checked inside the Action.
- R6 finfo, extension, size; private disk; random stored name; keep original name, MIME, size.
- R7 Oversized upload gives a plain message (bootstrap/app.php handler covers exam URLs).
- R8 Worksheet goes straight to the queue: no reviewer, no window.
- R9 document_type server-set and immutable; an exam cannot skip review.
- R10 One Action owns transitions, transaction + row lock, illegal throws.
- R11 Approve/reject; reject needs a comment.
- R12 Reviewer section scope. R13 No self-review.
- R14 Resubmit = new row, revision_of unique, only from rejected, only latest printable.
- R15 Excuse request and decision with note. R16 One excuse, one submission.
- R17 Queue of approved jobs sorted by needed_by, section filter. R18 Batch id. R19 Copies rules.
- R20 Mark printed (copies_printed, who, when, count once) and Reprint.
- R21 Authorized uuid download, no-store, nosniff, logged; no path in props.
- R22 Parent, receptionist, accountant: 403 everywhere.
- R23 Every change records who/when; audit rows ids and counts only.
- R24 Events: submitted, approved, rejected, printed, excuse decided; nothing sent.
- R25 Homework "Request printing". R26 Server menu list, Policy and route-abilities per route.
- Owner, 2026-12-31, on 6c: a coordinator sees the teacher's name (who collects the copies), never their email or the file's original name; every print job carries a type chip, a worksheet's reading "Worksheet (not reviewed)"; a pending late request from a past year leaves the reviewers' queue.
- R27 Home cards (coordinator in 6c with TeacherDashboardTest assertion updated; reviewer and teacher in 6d).
- R28 UI standards, shared components only, no new shared component.
- R29 Not built: parent timetable, notices, marks/CPA/skills/attendance grid changes, v1 import.

## States
new exam -> submitted; new worksheet -> approved; submitted -> approved|rejected; approved -> printed; printed -> printed (Reprint). Everything else throws.

## Tables (migrations after 2027_01_03_000001)
- examination_windows: year, term, section FKs, title, opens_at, closes_at, status, created_by, updated_by.
- examination_submissions: v1 columns (year/term ids) + uuid, window_id, document_type, needed_by, reviewed_at, unique excuse_request_id, unique revision_of; index (status, needed_by).
- examination_excuse_requests: v1 columns (year/term ids) + window_id, used_at.
- Download log = audit_events.

## PR split
- 6a task/6-windows-submit: tables, models, factories, policies; windows; submit, list, detail, download.
- 6b: review, revisions, excuses.
- 6c: worksheet upload, queue, batch, mark printed, reprint, coordinator menu and home.
- 6d: homework hook (homework/show.tsx per-file button, HomeworkController::show `can_print`, new route/Action in Examinations), teacher and reviewer cards.

## Golden fixtures
Chain A, A2 rejected, A3 approved (only A3 queued; A/A2 print throws; second child of A refused). Excuse opens one submission, second refused. Batch of 5: print_count 0 -> 1 each, marking again changes nothing.

## Adversarial
EXE renamed .pdf; 200 MB; ../ and unicode filename; other section download; guessed uuid 404; parent/receptionist/accountant 403; no-assignment 403; deactivated user; approve twice; print before approval; self-review incl. super_admin; window closes mid-upload (no orphan file); posted status/document_type ignored; two coordinators mark printed; post withdrawn after print request.

## v1
No exam code in the v1 fork or primary Apps Script (migration-named and SQL files not searched); schema only (docs/legacy/v1_schema_structure_only.sql lines 204-261). v1 windows have no section; excuses have no window or submission link.

## Docs to edit
PRD line 22 and 4.5 (worksheets skip reviewer), design sections 5 and 6, permission-matrix.csv, ui-redesign-status.md.
