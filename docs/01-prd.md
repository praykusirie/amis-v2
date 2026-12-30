# AMIS v2 – Product Requirements (PRD)

Status: DRAFT, waiting for school approval. Open questions are at the end.

## 1. Problem
The school runs two systems: a Google Apps Script + Sheets gradebook for Early Years and Primary, and a
PHP/MySQL web app (v1) for Secondary. Data is duplicated, primary lacks fees, admissions, planning, SMS,
exam printing and a parent portal, and the Sheets backend is slow and fragile.

## 2. Goal
One secure, fast web system for every section, used by staff and parents on phone or computer.

## 3. Users
| User | Main jobs |
|---|---|
| Super Admin | Manage users, settings, branding, backups |
| Head / Section Head | Oversee results, approve reports, plans and exams for their sections |
| Deputy | Same as head, limited to their band unless given "all classes" |
| Homeroom / Form Teacher | Attendance, comments, class report review |
| Assistant Teacher | Help homeroom with attendance and ratings |
| Subject Teacher | Marks, plans, homework, exam papers |
| Exam Reviewer | Approve or reject exam papers |
| Print Coordinator | Print approved papers and record copies |
| Admission Officer | Admissions register, student information |
| Accountant | Fees, invoices, payments |
| Parent | See all their children's reports, attendance, homework, fees |

## 4. Requirements by module
Each requirement has acceptance criteria (AC). "Must" = v2 launch, "Should" = soon after.

### 4.1 School structure and people (Must)
- Manage sections, year groups, classes, academic years and terms (lock, release, edit windows).
- Manage staff, students, guardians, enrollments and subject assignments for every section.
- AC: a student belongs to exactly one class per academic year; history of classes is kept.
- AC: a parent account can be linked to children in different sections; adding a sibling never creates a second parent.

### 4.2 Assessment and marks (Must)
- Scheme-driven marks entry: numeric weighted (CW/Mid/End), numeric primary, CPA ratings, Skill-3, Skill-4, Cambridge scales.
- AC: the marks grid validates as you type, autosaves, and shows saved/unsaved state.
- AC: a teacher can only enter marks for their assigned class/subject while the entry window is open.
- AC: changing a scheme's weights recalculates finals without code changes.
- AC: every mark change is audit-logged (who, when, before, after).

### 4.3 Report cards (Must)
- Generate, review, approve, publish and send report cards per section template.
- AC: a class of 30 report PDFs is generated in the background and zipped in under 2 minutes.
- AC: a report is sent to parents only after the homeroom comment exists and a head approved it.
- AC: parents can download published reports from the portal through a signed link.

### 4.4 Attendance (Must)
- Daily class attendance and term totals that feed report cards.

### 4.5 Exam and worksheet printing (Must)
- Submission windows with countdown; teacher uploads PDF with copies and instructions; reviewer approves
  or rejects with comment; print coordinator queue; revisions; excuse requests. Worksheets sent for
  printing need no window and no reviewer: they go straight to the print coordinator.
- AC: a rejected paper can be resubmitted and keeps its history.
- AC: students and parents can never access exam papers; every download is logged.
- AC: teachers get a notice on approve, reject and printed.

### 4.6 Planning and homework (Must)
- Schemes of work, lesson plans with approval, homework with files and due dates, for all sections.

### 4.7 Admissions and student information (Must)
- Admissions register with approve/enroll, guardians, health, SEN, discipline, financial clearance.

### 4.8 Finance (Must)
- Fee structures, invoices, payments, statements; family statement across children.

### 4.9 Messaging (Must)
- Email and SMS (RodSMS) through queues with logs and retries; SMS centre; WhatsApp if a provider exists (Should).

### 4.10 Parent portal (Must)
- Child switcher, reports, attendance, homework, exam timetable, fees, notices; mobile first.

### 4.11 Administration (Must)
- Roles and per-user permissions, branding, signatures, audit log, recycle bin, year rollover, stream transfer.

### 4.12 Migration (Must)
- Import v1 (MariaDB) and the primary Google Sheet into v2, re-runnable, with a report.

## 5. Non-functional requirements
- Security: OWASP Top 10 covered; 2FA mandatory for admin and super_admin, optional for all other roles; no default accounts; private file storage.
- Performance: normal pages under 500 ms on the current cPanel host.
- Availability: nightly off-server backups; restore tested every term.
- Accessibility: WCAG 2.2 AA. Mobile friendly. English first, ready for Swahili.
- Hosting: runs on cPanel (PHP 8.4, MariaDB 10.11) with cron, no Node or Redis on the server.

## 6. Out of scope for v2
Native mobile apps, online payments, multi-school tenancy.

## 7. Decisions (answered by the school, 2026-12-01)
1. **Primary grading:** the current Apps Script rules are correct. v2 reproduces them exactly
   (components, weights, CPA ratings, Skill-3/Skill-4); Phase 3 tests compare v2 results with the Sheet.
2. **Report cards:** a separate design per section (Early Years, Primary, Lower Secondary, IGCSE, A-Level),
   one `report_templates` row each.
3. **Primary exam review:** the Head of Primary reviews by default. Admin / Super Admin can assign the
   exam-reviewer role to other staff per section.
4. **Fees:** one invoice per child. Parents also see a family view with the combined total and balance
   across all their children (statement only, not a combined invoice).
5. **Parent login:** by email or phone number. Open detail: phone + password (no running cost) vs a
   one-time SMS code (costs per SMS). Proposed: phone + password, SMS used only for password reset.
6. **WhatsApp:** keep it, using the provider v1 is set up for (UltraMsg). Still to confirm the school has an
   active UltraMsg instance; v1's config only has placeholders.
7. **PHP version:** not confirmed ("8.1, probably"). Laravel 12 needs PHP 8.2+. Must be checked in cPanel
   MultiPHP Manager before staging; v2 can run on its own (sub)domain set to PHP 8.4 without touching v1.
