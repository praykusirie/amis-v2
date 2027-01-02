# UI redesign status

Mirror of the project memory file `ui-redesign-program`. Update both whenever a step finishes.

Direction: Preskool-style layout in our brand red, flat (1px borders, no box shadows). Page background is near white (`#fbfaf9`), cards and the sidebar are white, tables and list toolbars sit inside one card, KPI cards use tinted circle icons. Rules: year and term are automatic, status chips are pale, no invented numbers, follow the `amis-ui-standards` skill. Go-live is 4 Jan 2027, so UI work is done in small PRs that must not delay report cards.

| Module | Chosen option | PRs | State |
|---|---|---|---|
| School Setup | Option 3 home, option 1 lists, blended concept approved 2026-12-28 | #112 | Home page, tokens, KPI card, breadcrumbs under title, sidebar icon tiles, quick chips, list card and progress ring are built. Classes list is built in the new pattern (KPI strip, one list card, quick chips, Filters panel, Columns, Sort, table or card view, CSV export). Next: Sections, Year groups, Academic years in the same pattern. |
| Students, Attendance, Marks, Report cards, Parent dashboard | not started | | |

Packages approved by the owner 2026-12-28 and installed: `@radix-ui/react-popover` (Filters panel) and `recharts` (charts, with the shadcn chart wrapper). Not used for charts yet.

## 2026-12-28 update: class details and icon actions
- Classes list rows now use icon buttons with tooltips: View details (eye), Edit (pencil), and a More menu with Delete last (`IconRowActions`).
- New class details page `/classes/{id}` (`classes.show`, policy `view`): KPI cards (students, class staff, subjects with a teacher), class details card, class staff list, subjects and teachers list. Real data only, for the current academic year.
- Next: class edit form restyle, then Sections, Year groups and Academic years lists in the same pattern.
- Buttons now follow the reference: leading icon on every text button, 40px height, 10px radius (skill section 18). Forms sit inside a white card (FormPage) so they blend with the near-white page.
- Sections, Year groups and Academic years lists use the same pattern: KPI strip, one list card, icon row actions. School Setup list pages are done; next module needs the owner's pick.

## Students module (started 2026-12-28)
- Owner chose: list with KPI strip plus card toggle, and a profile with header card, KPI cards and tabs (2026-12-28).
- Built: students list (KPI strip, one list card, search, Filters, quick chips with server counts, table/card toggle, icon actions) and the profile (header card, KPI cards, tabs). Attendance ring and results tabs wait until those modules expose real data.
- Next: add/edit student form in the card + settings-row pattern, then the next module.

## 2026-12-28 sweep
- Done: shared RowActions renders icon buttons on every table; Staff list and profile; Subjects list; Add buttons carry icons everywhere; PR #112 reviewed (class details hides staff and teacher names without permission; one grouped count query).
- Still on the old layout (inherit the shared look only): class staff, teacher assignments, student subjects pages, assessment scheme/scale lists, leave requests, academic year details, Reports, Attendance, Imports, settings and login pages. Marks, CPA, skills, corrections, releases and the attendance register are data-entry grids and keep their layout until after go-live.

## 2026-12-28: PR #112 merged
- School Setup, Students, Staff and Subjects pages, shared components and icon row actions are on master.
- PR 2 (this branch, restarted from master): remaining pages. Order: teaching pages, assessment setup lists and academic year details, withdrawal requests, Reports/Attendance/Imports headers, settings and login, then student and staff forms. Data-entry grids stay as they are until after go-live (4 Jan 2027).

## 2026-12-28: PR 3 (data-entry pages)
- Marks entry, CPA and Skills: summary strip (students, entered of total, save state) and white card grids. Autosave, keyboard flow and entry logic untouched.
- Attendance register: four count cards (present, absent, late, not recorded) replace the text tally; list sits in a white card.
- Corrections and Releases already used cards; unchanged.
- Still pending: student and staff add/edit forms in settings-row layout, Reports, Imports and Attendance dashboard KPI strips, student profile rings (needs real attendance/results numbers), saved views (needs storage), school profile screen, top bar year/term text and global search.

## 2026-12-28: PR #115 merged; Preskool gap list A to F chosen (all, small PRs)
Study: /mnt/project-files/findings/pr115-gap-study-2026-12-28/gap-study.md
- A attendance register chips + search + day export: PR 4 (this branch)
- B marks/CPA/skills progress + missing-marks chips + export: next
- C student/staff form jump menu and section cards, E top bar year/term text + global search, D reports hub (backend), F scale/scheme list extras (backend): after B

## 2026-12-29: Report cards class run (4c)
- Reports > Report cards gets the class run screen in the new pattern (term gate alert, KPI strip, latest-run card with progress, one list card with toolbar, quick chips and a DataTable). Skill section 20 records the pattern. The single-card preview below it is unchanged.

## 2026-12-28: PRs #115 and #116 merged; gap B in PR 5
- B (marks, CPA, skills): per-student "x of y" progress, Missing/Complete chips (the list is fixed when the chip is chosen, so a row never vanishes under the cursor), Export class CSV. Save and keyboard logic untouched.
- Next: C (form jump menu and section cards), E (top bar year/term text, global search), then D and F (backend).

## 2026-12-28: #117 merged; gap C in PR 6
- C: `FormPage layout="sections"` gives each `FormSection` its own card and a sticky "Form sections" jump menu (anchors, keyboard friendly). Used by student and staff add/edit forms. Other forms keep the single card.
- Next: E (top bar year/term text, global search), then D and F (backend).

## 2026-12-28: #120 merged; gap E in PR 7
- E: top bar shows the current year and term as read-only text (shared Inertia prop `schoolTerms`, one query, `ListCurrentTermLabelsAction`). One label when both levels share a term, else per level. No year switcher.
- Global search was built in the next PR (see below); the sidebar menu search stays.
- Next: D (reports hub) and F (scale/scheme list extras), both with backend.

## 2026-12-28: #121 merged; global search in the next PR
- E part 2: top-bar search over students, staff and classes (`GET /search`, `GlobalSearchAction`, `components/global-search.tsx`). Opens with the Search button, "/" or Ctrl/Cmd+K; 2+ letters; 5 hits per group; debounced.
- Scoping mirrors each list page: students via `Student::visibleTo`, classes via `scopedSections()`, staff only for viewers who may list staff (limited viewers see own-section staff and cannot match by email); super_admin never listed to others. Results carry name, one detail line and a link only. Throttled to 60 a minute.
- Next: D (reports hub, backend), F (scale/scheme list extras, backend). Still unbuilt: saved views, school profile screen, profile rings.

## 2026-12-28: #122 merged; D1 reports hub restyle (front end only)
- Report group pages: each report card has an icon tile (`lib/report-icons.ts`, one icon per group) and an arrow.
- Report pages: KPI strip (rows found, filters applied, columns shown, data source only when the report has one) and the filters, chips and table in one `ListCard`. No backend, routes or permissions changed.
- D2 (report cards status strip and preview, with backend) and F (scale/scheme list extras, backend) are next; the "latest exports" strip was left out of D1 because it needs data from the server.

## 2026-12-28: #124 merged; F (safe subset) in the next PR
- D1 merged (#124). D2 (report cards status strip) is SKIPPED for now: the 4d agent (4d-2) rebuilds the Report cards status area; revisit when that thread says 4d-2 is merged.
- F, safe subset, front end only: grade scale and rating scale lists get quick chips (All versions / Latest only, with counts) and rows that expand in place (`components/assessment/expandable-list.tsx`, `lib/scale-versions.ts`); the scheme list gets result-type chips. "Set as default" and a bulk bar were NOT built: scales are versioned and used by released results, so they have no default and a bulk delete is risky. Awaiting the owner's choice on the decision card; this is the recommended option.

## 2026-12-28: #127 merged; school profile in the next PR, old-UI audit done
- School profile (School Setup > School Profile, `/school-setup/profile`): school name, motto, phone, email, address, website. Stored in the existing `settings` table (no new table); name and motto are the same rows report cards read (`reports.school_name`, `reports.school_motto`), contact fields are new `school.*` keys (`Core\Support\SchoolProfile`, closed key list). Saving needs the same permission as report settings (`reports.templates.manage`, via the Setting policy); everyone with `sections.view` sees it read-only. Audit action `school_profile.saved` names keys, never values. Logos stay on the report card branding page.
- Audit of old-looking pages (next PR, all front end): settings pages (profile, password, two-factor, appearance), term schemes (also two identical pencil icons per row), withdrawal requests (no KPI strip/list card), imports (title in top bar, no breadcrumb), teaching index pages (class staff, teacher assignments, student subjects). Left alone for now: class and subject comment grids (4d touches them), login pages (own layout, not compared with Preskool).

## 2026-12-29: #129 merged; old-page fixes in the next PR
- School profile merged (#129).
- Term schemes: KPI strip (links, can change, locked, needs attention), status chips with counts, one list card. The two identical pencil icons are fixed: "Default" now has its own star icon (`iconFor` in `components/data-table/row-actions.tsx`, with a unit test).
- Withdrawal requests: KPI strip and status chips with counts replace the dropdown; counts come from the server inside the viewer's own scope (`counts` prop, test added in `LeaveRequestScopingTest`).
- Imports (students, staff, teaching load): 32px page title with breadcrumb above the stepper, card heading reads "Choose a file".
- Settings pages: one shared layout change (`layouts/settings/layout.tsx`): page title and breadcrumb, a left menu card with icons and a pale-brand active item, content in one white card.
- Still left alone: teaching index pages (class staff, teacher assignments, student subjects: card plus table per class, fine for now), class and subject comment grids (4d touches them), login pages (own layout).

## 2026-12-29: import entry points
- Import is now an Import button on the Students, Staff and Teacher Assignments lists. The upload step is a pop-up (`components/imports/import-dialog.tsx`); check, review, import and result stay as pages. Old upload addresses redirect to the list with the pop-up open; the three sidebar entries are gone. Owner chose the pop-up option on 2026-12-28.

## 2026-12-29: attendance ring on the student profile
- Student profile header shows this term's attendance (ring plus present/late, absent, excused and days recorded), only to people who may open the student's class history (`viewHistory`). No term running or nothing recorded shows no ring, never 0%. Saved views (Students only) is next; results ring waits for after report card work.

## 2026-12-29: blend rule sweep
- Found and fixed screens missing the white-card-on-near-white-page rule: subject new/edit forms (now in a card), My exports (list card), absences grid, attendance dashboard/register/term totals/closures, release and correction lists, permission groups. Merged: #132 (attendance ring on the student profile).

## 2026-12-29: saved views (Students)
- New `saved_views` table (per person, per list, name + allow-listed filter keys, max 10 per list, private to the owner). Views menu in the Students list toolbar: apply, save current filters, delete. Only the Students list for now (owner choice); more lists get it by adding the page key to `SavedViewPages`.

## 2026-12-29: avatars (photo or initials)
- One shared `PersonAvatar` (`components/person-avatar.tsx`, helpers in `lib/person-photo.ts`) shows the photo through the existing authorized `/students/{id}/photo` and `/staff/{id}/photo` routes, with initials when there is no photo. `PersonCell` uses it, so the Students list and cards, Staff list and profile, class details staff, class staff, teacher assignments, student subjects, withdrawal requests, student profile siblings and global search all show avatars. The server sends only a `has_photo` boolean, never a file path.
- Parent report-cards page: no photo on purpose. Guardians fail `StudentPolicy::view`, so the photo route would refuse them; the policy was not loosened. The report cards pupil selector and class-run were not touched (report card work).

## 2026-12-29: sticky top bar and sidebar folds after a pick
- The top bar is now sticky (fixed 4rem height) so title area scrolls but search, term and the menu button stay on screen. Things that stick under it moved down: list table headers (`top-16`, and `ListCard` now clips with `overflow-clip` so its table header can stick), permission group headers, the form jump menu. Picking a page in the sidebar folds it to the icon rail (the phone drawer closes); the top-bar button or Ctrl/Cmd+B reopens it, and the state is remembered. In the rail, a click on a parent item reopens the menu and closed groups stay reachable.

## 2026-12-29: role-scoped experience
- Plan: `/mnt/project-files/plans/role-scoped-experience-plan-2026-12-29.md`. Order: PR 1 (#139, merged) server rules; PR 1b homeroom marks; PR 2 sidebar from the server list; primary pill buttons for CPA and skills (plan and a row mock first); PR 3 role dashboards.
- PR 1 (#139): School Setup pages admin only (Academic Years also for people who open and close terms); teachers list and open only their own classes; comment pages and the parent report cards page refuse people who do not belong; the server sends `navigation.denied` (menu only, fails open, nothing reads it until PR 2).
- PR 1b: a secondary homeroom teacher enters marks only for the subjects assigned to them and sees every subject of their own class read-only (rule lives only in `MarkAccess`: `canEnter`, `canView`, `viewsAnythingIn`). `php artisan readiness:homeroom-without-assignments` prints counts only for the pre-go-live check. Subject comments follow entering, so a homeroom teacher writes subject comments only for assigned subjects.

## 2026-12-29: sidebar follows the server list (role PR 2)
- `filterNav` takes the server's `navigation.denied` route names and drops those entries on top of the permission rules (a parent whose own page is listed but that has visible children stays as a plain heading). No list, or an empty one, changes nothing, so a server failure never empties the menu. Classes and Academic Years moved from School Setup to the Academics group, so School Setup (Overview, School Profile, Sections, Year Groups) disappears completely for non-admins. Class pages no longer show a School Setup crumb (a teacher cannot open it).

## 2026-12-29: rating pills (CPA and skills)
- Owner decision: primary teachers pick a pill, as in the Apps Script, not a dropdown. `RatingPills` (`components/assessment/rating-pills.tsx`, pure helpers in `lib/rating-pills.ts`) replaces the dropdown in the CPA and skills grids. Levels are shown lowest to highest (NI, Dev, Pro; Em, Dev, Sec; Em, Dev, Meet, Exc) with a legend of short label plus full name; Skill-4 is stored highest first and is only displayed reversed, every pill saves its own stored id. The lowest level is a pale red tint with an arrow mark, the selected pill has a check mark. Tapping the selected pill changes nothing; Clear stays a separate button. Radio group: Tab enters at the chosen pill, arrow keys move and choose, 44 px targets. Saving, versions, conflicts, the locked chip, chips, progress and export are untouched.

## 2026-12-29: teacher dashboard (role PR 3a)
- Owner approved the dashboard concept (teacher first, then admin and heads, then parent). Teachers (subject, homeroom and assistant teachers who are not section leaders) now get their own dashboard: greeting card with role chips and quick actions (only the ones their role may use), four number cards (registers to record, marks to enter, ratings missing, comments to write), "My classes" cards with progress bars, a To do list with a button to the right page, and a "This term" ring. The three empty "—" placeholder cards are gone for everyone; people with no cards see a plain "Nothing for you on this page yet".
- The numbers are the grids' own numbers: `Core\Support\TeacherDashboard` calls each grid's own `allowed()` and `build()` (marks, CPA, skills, class and subject comments) and the attendance access rules, so the dashboard cannot show a class or subject the grid refuses. Locked pupils (approved or published report card) are not counted as work. Primary teachers never get a subject comments count. The page loads the numbers deferred, with a skeleton.
- Section leaders, office roles and parents keep what they had (attendance cards) until their own dashboards: admin and heads next (PR 3b), then parent (PR 3c).

## 2026-12-30: admin and heads dashboard (role PR 3b)
- Admin, section heads and deputies now get their own dashboard (`kind` "leader"): greeting card with scope line ("Whole school", the head's sections, or the deputy's band), role chips and quick actions, four number cards (present today with a dash when there is no register or no open term, classes with no register, report cards waiting for approval, pending withdrawal requests), "Students by section" bars, a five-day "Attendance this week" strip and a To do list. Cards the viewer may not use are hidden, not shown as zero.
- Every number comes from the same code as the page it links to: attendance from `AttendanceAccess` and `AttendanceSnapshot`, students from `Student::visibleTo`, withdrawals from `StudentLeaveRequest::visibleTo`, report cards waiting from `ReportScope` and the same ready, approved and published rules as the Report cards page (only with `reports.approve`). Each card has a test that compares it with its page. Only admins see a count of secondary homeroom teachers without a subject (count only, no names). Left out on purpose: recent activity (audit rows hold names and values), marks entered by section and the class-by-day heatmap (too slow, not needed for a decision).
- Speed on the fake demo school, no cache: 39 to 68 ms and 73 to 78 queries for admin, heads and deputies (limit 1.5 s). The page loads the numbers deferred with a skeleton.
- Finding, unchanged: a deputy's Students list scope (all three secondary sections, `User::scopedSections`) is wider than their attendance and marks band; the dashboard shows each number in the scope of its own page and the tests document this.
- `TodoList` moved to `components/dashboard/todo-list.tsx` and is shared with the teacher dashboard.

## 2026-12-30: marks entry inputs, PR A (display only)
- Study and concept: inputs findings in the project files (owner chose all items, built one PR at a time, each tested by the owner; Enter keeps going down the column).
- PR A: one summary bar (`components/assessment/grid-summary-bar.tsx`) replaces the three number cards on marks, CPA and skills; marks column headers say "0 to 100 · counts 25%" (`max` from the one `MarkInput::MAX` constant the server enforces, `weight` from the scheme; the 25/25/50 are weights, not the entry range); the error text sits above the grid; Esc puts back the last saved mark (reducer action `revert`, sends nothing); calculated columns show a dash until every mark of the row is in (`isRowComplete`).
- Not changed: saving, versions, the locked-pupil chip and 423 message, MarkAccess, scheme data, keyboard flow.
- Next: PR B (density switch, lighter cell look), PR C (phone cards), PR D (left and right arrows), each after the owner has tested the one before.

## 2026-12-30: marks entry inputs, PR B (density and cell look)
- Owner (2026-12-30): build B, C and D now, no waiting for two weeks of live use; main agent agrees with safeguards (small revertable PRs, bad-mark verdicts unchanged, caret rule for arrows, 40 pupils at 375 px for phone cards).
- PR B: Comfortable | Compact switch on the marks grid (`components/assessment/grid-density-toggle.tsx`, `lib/grid-density.ts`; comfortable is the default and today's size; compact only from tablet width up, remembered on the device in localStorage `grid-density`); lighter cell look (tinted cell, border on hover, the dark double focus ring unchanged). Compact rows are 49 px instead of 69 px and hide the per-row progress bar. Saving, locks, scheme data and the server's mark checks are untouched (SaveMarksTest already covers 101, negative, ABS, letters, 1e3, blank).
- Next: PR C (phone cards), PR D (left and right arrows only when the caret is at the edge of the text).

## 2026-12-30: marks entry inputs, PR C (phone cards)
- Below tablet width (`md`) the marks table turns into one card per pupil: name and admission number, then each mark as a labelled row with its 64 x 44 px cell, then the calculated parts, average and grade in a two-column block. Pure CSS (one input per cell, same refs, same saving, same keyboard handlers); the desktop table is unchanged (checked: header and 69 px rows).
- Checked at 375 px: no sideways scroll, 44 px tap targets, saving still works from the card view, 40 pupils (6 real plus 34 copied in the browser, not saved) give no sideways scroll.
- Next: PR D, left and right arrows only when the caret is at the edge of the text.

## 2026-12-30: marks entry inputs, PR D (left and right arrows)
- In the marks grid the Left and Right arrows jump to the neighbouring cell only when the caret is already at that edge of the number, or the whole value is selected (after Tab), or the cell is empty; otherwise the caret moves inside the number so one digit can still be corrected. The first and last column stay put. Up, Down and Enter are unchanged (Enter goes down). Logic in `lib/grid-keys.ts` (`horizontalMove`, unit tested); the current cell is committed before moving, as with Enter.
- Not changed: saving, versions, locks, scheme data, the server's mark checks. CPA and skills grids (pills) are untouched.
- This closes the marks input redesign (A summary bar, hint and Esc, B density and cell look, C phone cards, D arrows).


## 2026-12-30: sign-in pages with the school photo (variant B, owner choice)
- One shared layout, `layouts/auth/auth-simple-layout.tsx`, now serves login, forgot and reset password, two-factor, verify email, confirm password and the portal activation page: the form on the left, a rounded photo of the school building with a glass note ("Truth Above All") on the right on large screens, and a short photo banner above the form on phones and tablets.
- The photo is the school's own website hero (building only, no pupils): `resources/images/school-building.jpg`. Do not add photos of pupils or staff without the school's approval.
- New `components/password-input.tsx`: a Show password switch (a real button, named "Show password" or "Hide password") used on login, reset and confirm password.
- Not changed: every route, field name, label ("Email or phone number"), validation, throttling and the portal activation logic and tests. No "Keep me signed in" option: sign-in has no remember-me today and adding it is a security change, so it needs its own reviewed PR.
- Checked on the fake school at 1440, 820 and 375 px: no sideways scroll, Show password works, a wrong password shows the error, a real login still reaches the dashboard.

## 2026-12-30: student profile, "Latest released results" card
- The owner asked for a results ring; no report card layout prints an overall average, so a ring would show a number the school never gives out. Built instead (plan approved by the main thread): a plain card on the profile Overview tab with subject, mark and grade for the newest released term. No overall figure, rank, parts or comments.
- Who sees it: whoever `ResultSnapshotPolicy::staffSectionIds` allows, per section of the subject: admins every section, heads and deputies their own sections. Teachers, homeroom teachers and parents get nothing. No new permission, no migration, no new route.
- What it reads: `Assessment\Support\StudentLatestResults` (one query): snapshots of a released, not withdrawn section release, the latest version of each subject, the newest term that has any. Unlike `ParentResults` it does NOT apply the Phase 10 fee hold or the report card publish gate: those protect what a parent may see, not what the school's own leaders may see.

## 2026-12-30: pills, arrow keys only move focus (go-live fix)
- In the CPA and skills pills the arrow keys used to select the pill they landed on, so arrowing across a row saved every value passed over (each a new version). Now arrows, Home and End only MOVE focus; Space or Enter (or a tap) picks the focused pill. Tab, the chosen-pill entry point, Clear, saving, locks and layout are unchanged. Single change in `components/assessment/rating-pills.tsx`; skill section 19 updated. Found in the 375 px and keyboard pass (`/mnt/project-files/reviews/grids-375px-keyboard-pass-2026-12-30.md`).

## 2026-12-30: role menu fixes (PR R) and a portal list bug
- Owner decisions (2026-12-30): the accountant loses Parent portal access; a CPA-only subject teacher loses Attendance reports from the menu (they keep Results reports); reception loses School closures; everything else in the menus stays (assistants keep Report cards, Results reports and Absences; heads keep Report card branding; the print coordinator is unchanged).
- Server side: `parents.manage` is no longer given to the accountant (seeder and permission matrix), so `/portal-access` answers 403 for them; the closures page needs `attendance.daily.manage` (heads, deputies, teachers, admin) instead of `attendance.daily.view`; the attendance reports menu entry is left out for anyone with no attendance access and no numeric marks to enter (`AllowedNavigation`). The attendance reports page itself keeps its own scope: a CPA-only teacher gets only the assessment-absences card, and the three register cards are refused.
- Release step (real database): untick `parents.manage` for the accountant role on the Roles screen (the seeder only changes new databases).
- Bug found while checking (existing, on master): the Parent portal access list returned a 500 for every user as soon as one guardian existed, because the controller read `children_count` while the count is aliased as `children`. Fixed with a test.

## 2026-12-30: marks entry on a phone (shorter page for a class of 40)
- Owner chose "build it as shown" after the mock (`/mnt/project-files/findings/marks-phone-2026-12-30/index.html`). Phones only (below the md breakpoint); the laptop and tablet views are unchanged.
- Class, Subject and Term fold into one line with a Change button once a grid is showing (the menus come back on Change and fold again after a choice). One status line ("All saved, 120 / 120 marks") with a more-actions menu (Clear this mark, Clear grid, Export class) in place of the two button rows. Filter chips scroll sideways in one row. A sticky **Jump to pupil** search (`components/assessment/jump-to-pupil.tsx`, logic in `lib/jump-to-pupil.ts`) shows for more than 8 pupils: type a name or admission number, tap, and the page goes to that card with the first mark box focused. Pupil cards are compact: name with average and grade on the right, the marks in one row of boxes (still 44 px high); the part columns are hidden on phones.
- Measured on the fake school, 40-pupil Year 4A at 375 px: page 12,362 px to 6,402 px (15 to 8 screens), first mark box 831 px to 549 px (on the first screen); every box still 44 px or more, no sideways scroll. Saving, locks, the saved tick, the 0 to 100 hint, Esc and Enter (moves down) unchanged; checked by typing a mark (one save, moved to the next pupil, restored).

## 2026-12-30: CPA and skills ratings on a phone
- Same recipe as marks entry (#161), below the md breakpoint only; laptop and tablet views are unchanged. Display only: pills (arrows move focus, Space/Enter/tap pick, tapping the chosen pill does nothing), saving, locks, versions, the locked chip and Clear are untouched.
- Class (and subject on CPA) fold into one line with a Change button once a grid shows. One status line with a more-actions menu (Clear this rating, Clear grid, Export class). Chips scroll sideways. Sticky Jump to pupil search for more than 8 pupils (same component as marks; picks the pupil, opens the skills card, focuses the first pill). Skills: the three level boxes with descriptions collapse into one "Levels · Em Dev Sec · What they mean" row.
- Measured on the fake school: CPA Year 4A (40 pupils, 375 px) the first pupil rows are now on the first screen (grid starts at 540 px instead of 745 px), page 3,575 to 3,364 px; skills Nursery (10 pupils) first pill 982 to 721 px, page 3,318 to 3,057 px; no sideways scroll, every pill 44 px or more. CPA table kept (a card layout would be longer: about 256 px per pupil against about 75 px now).

## 2026-12-30: teaching pages (class staff, teacher assignments, optional subjects) in the list pattern
- The three per-class pages now match the other lists: number cards from the rows on the page (class staff: homeroom teacher and assistants; teacher assignments: assignments, teachers, subjects; optional subjects: enrolments, pupils, subjects; a dash when unknown), the table inside one white list card with the year filter on top, and an Assign / Enrol button with an icon that opens the same form in a pop-up. Same fields, saving and permissions; Remove and its confirmation are unchanged. Front end only.
- The pop-up stays open when a save is refused and shows the reason inside it (field errors under the fields; rule errors such as "The subject and class belong to different sections" at the top of the form). Focus returns to the Assign button on close. New: `components/teaching/assign-dialog.tsx`, `lib/teaching-kpis.ts` (9 mutations on it, all caught).
- Bug found and fixed on the way (shared): `DataTable` sent every body cell through the table library's FlexRender, so any page update remounted all cells. Avatars reloaded their photos on every keystroke and those requests used up the one-time validation errors of a form on the same page (errors never showed). Cells are now called directly from the page's columns; guarded by `data-table/data-table.test.ts`. This fixes the same race on every list page that has avatars and a form.
- Overview pages (the list of all classes) are T2, a separate PR.

## 2026-12-30: several classes and subjects at once, step 1 (server only, no screen change yet)
- Owner request: a teacher can have several classes and subjects in one save (Maths in 7A and 7B and ICT in 9A and 9B; Science in 3A and 3B, Global Perspectives in 4A, French in 1A and 1B; some teachers teach both primary and secondary), and one pupil can get several optional subjects. Design approved by the owner (groups of classes and subjects feeding one pair list: concept claude.ai/artifact/RkyVgRwWkyqS4TsmJzGiip, plan `/mnt/project-files/plans/multi-assign-plan-2026-12-30.md`). The screens are step 2 (M2).
- `POST /teacher-assignments/bulk` (teacher, year, up to 200 class and subject pairs) and `subject_ids[]` on the optional-subject form (up to 20). Every pair is judged by the same rules as a single assignment (same section for subject and class, the actor allowed in the section of EACH pair, active staff teacher); one broken pair refuses the whole save and names it, nothing saved. Admin and super admin can save a teacher of both sides in one go; a head can only save pairs in their own sections. Pairs that already exist are skipped and counted ("3 added, 1 already existed."), and a unique-key race between two admins counts the same way, never an error. One audit row per created row, ids only. Marks entry code is untouched; a test proves a new assignment gives entry for exactly those pairs.
- New: `Core\Actions\AssignTeacherBulkAction`, `AssignStudentSubjectBulkAction`, `AssignTeacherBulkRequest`; `AssignTeacherAction::validateTeacher/validatePair` and `AssignStudentSubjectAction::validate` are now public so single and bulk share the rules.

## 2026-12-30: several classes and subjects at once, step 2 (screens)
- New shared `MultiSelect` (`components/ui/multi-select.tsx`, logic and tests in `lib/multi-select.ts`): searchable, stays open while you tick, chips with remove, Select all per heading, locked items. It opens in the page flow, not as a floating layer (a floating list lost focus inside a pop-up form).
- Teacher assignments overview: "Assign by teacher" pop-up (`components/teaching/assign-by-teacher.tsx`). Pick a teacher, add one group per set of classes with the same subjects, see one merged list of pairs by section, leave a pair out, save together. Existing pairs show as "Already assigned, skipped"; a group only offers the subjects of its classes' sections; the pop-up lists the classes of every section the person may touch, even when the overview is filtered to one section. Server: `Core\Http\Controllers\TeacherAssignmentController::assignByTeacherData` (teachers, subjects, current year, existing pairs).
- Per-class pages: teacher assignments takes several subjects in one save (same bulk endpoint, one class); optional subjects takes several subjects for one pupil, with the ones the pupil already has locked as "Already enrolled".

## 2026-12-30: counts on the all-classes pages (T2)
- Teacher Assignments and Optional Subjects (all classes) now show a count per class for the current academic year and a third number card: Teacher Assignments "Without teachers" (classes with no teacher assigned this year), Optional Subjects "Enrolments" (the total). Class Staff keeps its count and gains "Without staff".
- `ClassOverview` takes one `count` prop (`components/class-overview.tsx`, figures in `lib/overview-counts.ts`). Server: `withCount` on the new `SchoolClass::teacherAssignments()` and `studentSubjects()` relations in the same query as the list (a test fails if the page runs a query per class); scoped like the list itself, so a head only sees counts for their own sections; with no current year every class shows 0.


## 2026-12-30: saved views on Staff and Classes (V)
- The Views menu (`components/saved-views-menu.tsx`) now also sits on the Staff and Classes lists, using the existing `saved_views` table: no new table, route, permission or package. Page keys `staff` (search, role, active, section_id, sort, dir) and `classes` (q, section_id, status) are added to `Core\Support\SavedViewPages`; anything outside a list's own keys is dropped. A person can only save a view on a list they may open (staff: `viewAny` or the limited section-leader view; classes: `viewAny`), and each list sends only that person's own views for that list.
- To add another list: add its page key, filter keys and door in `SavedViewPages`, pass `savedViews` from its controller and mount `SavedViewsMenu` with an `onApply` that sets every key (empty ones to undefined so old filters clear).

## 2026-12-30: myAMIS name and crest, step B1
- Browser title is "page · myAMIS", the tab has the torch icon, and the sidebar header shows the school crest with "myAMIS" (rail: shield only). `APP_NAME`, config, emails and PDFs are untouched (the school keeps AMIS there).
- New opt-in busy state on `Button` (`loading`, `loadingText`, `succeeded`, `successText`, new `dark` variant), `CrestMark` and the crest `InlineSpinner` (12 existing "Saving…" spinners). No page passes `loading` yet: that is B2 (about 30 Save and Create buttons; the marks, CPA, skills and attendance grids are excluded). Then B3 page-change loader (GET navigations only, kill switch, never on the four grids; merge after go-live week unless the owner tested it), B4 start screen, B5 long jobs.
- Assets (small, never the 130 KB original): `resources/images/myamis-shield-{96,192}.webp` (flame erased), `myamis-flame-{96,192}.webp` (the animated flame), `myamis-shield-static-96.webp`; `public/favicon-{16,32}.png`, `apple-touch-icon.png`.

## 2026-12-30: myAMIS step B2 (Save and Create buttons use the busy look)
- About 25 Save, Create, Add, Assign, Import, Confirm and sign-in buttons now pass `loading` (with their own busy words, for example "Creating…", "Assigning…", "Logging in…"): disabled at once, white with the crest after 300 ms, never shrinks. The shared `FormActions` carries most create and edit forms (staff, students, classes, year groups, sections, guardians, scales and schemes). Sign-in, password reset, confirm-password and the two-factor page use the same look.
- Left out on purpose: the marks, CPA, skills and attendance register pages and their buttons, the release and correction screens, Homework, and the parent portal pages (other agents own them).

## 2026-12-30: myAMIS step B3 (page-change loader, crest tab icon)
- Slow page changes show the crest and a sentence ("Opening classes…", "Still working…" after 8 s) over the content after 1.5 s; the thin red line shows after 250 ms. Only plain GET changes from one page to another count. Never for form posts, filters on the same page, partial reloads, polling, prefetch or background saves, and never on or towards marks, absences, CPA, skills, comments, corrections, releases or the attendance register. Mounted in `AppSidebarLayout` only (portal layout untouched). Kill switch `PAGE_LOADER_ENABLED` in `lib/page-loader.ts`.
- Owner request: the torch tab icon is replaced by the full school crest (shield) at 16, 32, 96 and 180 px.
- Gotcha found in the browser: hovering a menu link starts a prefetch request with the same address as the real visit; the loader ignores prefetch and background requests so it cannot be hidden or ended by them.

## 2026-12-30: myAMIS step B4 (start screen)
- Once after signing in, the staff layout shows the crest, "myAMIS" and "Welcome. Opening your school…" for 1.8 s, then fades. A click or key press skips it. Reduced motion: still crest, 1 s. Remembered per browser tab and person (sessionStorage), cleared by Log out; never on later page changes, reloads, the daily entry pages, the login page or the parent portal. Kill switch `START_SCREEN_ENABLED` in `lib/start-screen.ts`.

## 2026-12-30: myAMIS step B5 (long jobs)
- Import checking and committing screens (`ImportStatusPanel`) and a new banner on My exports show the crest breathing, what is happening, a real row count when the job has reported one, otherwise "This can take a minute." and that leaving the page is fine. Report card runs (`class-run.tsx`) and the Report cards page are left alone (Phase 4 area, and not touched while the email dispatch work builds on them).

## 2026-12-31: sticky table headers on lists and plain tables
- Found by scrolling 39 pages at 1280 and 1920 px: lists lost their sticky header whenever the columns did not fit (Students at 1280 px), and plain tables never had one (Attendance dashboard, Term totals, Corrections, Release results, optional subjects card, Planning import preview, Compare roles). Now `DataTable` and the new `StickyTable` use the same two rules (`lib/table-fit.ts`): fits, the header sticks under the top bar; too wide, the table scrolls in its own box with the header stuck inside it. The daily entry grids (marks, CPA, absences) are the next PR.
- Background rule check (page near-white, boxes white with a border): every table and list checked on 28 pages was already in a white box. Fixed: pupil comment cards (Class and Subject comments) and the Access history list on a staff profile. Left alone: Homework detail (`bg-white`, Phase 8 area) and the Parent portal pages.

## 2026-12-31: sticky header on the daily entry grids
- Marks, CPA and Absences grids now keep their header row in view like the lists: grid fits, header sticks under the top bar; grid too wide for the screen (many columns, narrow window), it scrolls in its own box with the header stuck inside. Display only: saving, locks, keys (Enter down, arrows, Esc undo), density and phone cards unchanged. Skills and comments are cards, not tables.

## 2026-12-31: exam papers and submission windows (Phase 6a)
- New pages use the shared list, form and status patterns: Exam papers (number cards, open windows with countdown, quick chips, table), Submit a paper, one paper, Exam windows. No new shared component.

## 2026-12-31: sidebar current-page look (option C)
- The page you are on now shows as a pale red box with a red icon and text, plus a 3 px red bar on the sidebar edge (`NavIcon`, `ActiveBar`, `MENU_BUTTON_CLASS` in `components/nav-main.tsx`). The old red tile was cut by the folded menu's rounded edge (28 px tile in a 32 px button with padding). Folded menu: each item is a full 40 px centered box, the icon rail is 3.5rem wide (was 3rem), the crest and user avatar are centered with the icons, labels and chevrons are hidden. The current link carries `aria-current="page"`. Parent items (none in the menu today) get the same look.

## 2026-12-31: exam review, resubmission and late requests (Phase 6b)
- New pages use the shared list, form and status patterns: Review papers, Late requests; approve and reject use the shared dialog with a text box. No new shared component.

## 2026-12-31: print queue and worksheets (Phase 6c)
- Print queue, Print worksheets and Send a worksheet use the shared list, form, chip and dialog patterns. Row selection is a checkbox column local to the print queue. No new shared component.

## 2027-01-02: delegated roles P2b (Roles list, create and edit pages)
- New: Roles list `/roles`, create `/roles/create`, edit `/roles/{role}/edit` (custom roles only); sidebar Roles now opens the list; built-in roles keep their permissions on the existing Role permissions screen. Files: `pages/identity/roles/{index,form}.tsx`, `lib/role-levels.ts`, `lib/role-draft.ts`, server `Identity/Support/RoleListing.php`. Skill section 23.

## 2027-01-02: delegated roles P3b (manager access panel screen)
- The staff profile access panel now also opens for heads and deputies over staff below them in their own sections. Every Grant, Revoke and Reset asks first with a one-sentence preview. Switches that are off show the server's own refusal text. Heads and deputies see a one-line note instead of the panel for a head or deputy (admin-only). No new shared component; skill section 23 updated.

## 2027-01-02: delegated roles P4 (managers assign sections)
- New: a Sections card on the staff profile (`PUT /staff/{staff}/sections`). Heads and deputies give or take away sections for staff below them, only sections they look after, never leaving someone with none, and not while the person still has class staff or this year's subject assignments there. Admin may also leave someone with none and sees a warning instead of a lock. Permission `staff.sections.assign_below` (data migration, run `php artisan migrate`). A teacher who works in both primary and secondary can only be changed by an admin. No new shared component; skill section 23 updated.

## 2027-01-02: staff photo for section leaders
- `/staff/{id}/photo` now also opens for a head or deputy when the staff member is in the limited staff view for them (own sections, never a super admin), so the avatar on that page loads instead of a 403. Changing or removing a photo still needs `staff.manage`. Route sweep entry accepts `staff.view` or `staff.roles.assign_limited`.
