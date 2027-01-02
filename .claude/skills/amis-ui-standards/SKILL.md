---
name: amis-ui-standards
description: Use on every AMIS v2 task that adds or changes a page, form, table, dialog, toast, loader, import screen, permissions screen or dashboard. Sets the UI rules, system patterns and manual-check list.
---

# AMIS v2 UI standards

Users are teachers, heads, receptionists, accountants and parents at all levels of computer skill, many on phones (375 px). The look follows the primary Apps Script app (brand red, warm page background, clean tables), done properly with shadcn/ui. Calm and data-first, not a consumer-app trend: neutral surfaces, white cards, one brand-red accent, subtle borders, no gradients or glass.

## 0. Workflow (registry first)
1. Before building a page, list what already exists: `resources/js/components/ui`, `resources/js/components`, and the shadcn registry (shadcn MCP if available, else `npx shadcn@latest search` / `add`). Reuse or install; never hand-write a dialog, table, combobox, command menu or form primitive from memory.
2. Approved standard UI dependencies (approved by the user 2026-12-16): `sonner` (toasts) and `@tanstack/react-table` (DataTable). Any other npm package: ask first and confirm it exists on npmjs.com and is maintained.
3. Tailwind v4, lucide-react only for icons (16 px in buttons, 20 px in navigation, 24 px in empty states). Do not mix icon libraries.

## 1. Do not (the gate: any of these is a defect)
- No `window.confirm`, `alert` or `prompt`. Use `AlertDialog` / `Dialog`.
- No redirect after a write without a visible success message. Every flashed `status` or `message` reaches the screen as a toast.
- No blank screen while data loads. Skeleton, spinner or progress.
- No page without loading, empty and error states.
- No hex colours, inline styles or raw Tailwind palette colours. Theme tokens only.
- No colour as the only signal. Pair it with an icon or text.
- No icon-only button without `aria-label` and a tooltip. Icon-only only for familiar actions (edit, more, close).
- No validation errors in a toast or modal. Next to the field.
- No hand-copied shadcn component or competing component.
- No nested dialogs. No more than one primary button per view.
- No jargon or raw role keys (`head_of_primary` shows "Head of Primary").
- No touch target under 44 px. Nothing essential behind hover.
- No silently disabled button: say why (tooltip or helper text).
- No `outline: none` without a replacement. The focus ring is a token.
- No raw errors, stack traces or SQL shown to users.

## 2. Design tokens
- Semantic tokens only: `background`, `foreground`, `card`, `popover`, `primary`, `secondary`, `muted`, `accent`, `destructive`, `success`, `warning`, `info`, `border`, `input`, `ring`, `chart-1..5`, each with its `-foreground` where it applies. Defined as OKLCH CSS variables in `:root` and exposed through `@theme inline` (as the shadcn Tailwind v4 scaffold does). Add new tokens there, never in a component.
- Contrast: 4.5:1 body text, 3:1 large text and UI components (WCAG 2.2 AA). Check every token pair, and dark mode if it is supported.
- Brand red is an accent: primary actions, active navigation, emphasis. Not a large surface, not body text. `destructive` is its own token, visibly distinct from `primary`, so "brand" and "error" never look alike.
- One scale each: spacing 4/8/12/16/24/32, radius (theme `--radius`), type 12/14/16/20/24, elevation = none: flat cards with a 1px border, never a box shadow (see section 17).

## 3. Page anatomy
`PageHeader` (title, one-line description, primary action on the right), then toolbar (search, filters, bulk actions), then content, then pagination. Breadcrumbs stay. Spacing comes from the shared layout. Tabs and table state live in the URL so refresh and back/forward work.

## 4. Role home screens
Each role lands on a home that answers "what do I do next". Every card has one metric, one sentence of context and one next action. Not decorative.
- Teacher: classes today, attendance to record, marks to enter, exam uploads due.
- Head of Primary / Secondary and deputies: exam reviews pending, excuse requests, report-comment approvals, unrecorded classes.
- Reception: today's attendance snapshot, unrecorded classes.
- Accountant: fee holds, report blocks, invoices needing action.
- Print coordinator: print queue by `needed_by`, batches ready.
- Admin: exceptions, imports, permission changes, audit activity.
- Parent: children, reports, attendance, fees.
(Built as each module lands; a module's task builds its role's cards.)

## 5. Tables (shared DataTable on `@tanstack/react-table`)
- One shared `DataTable`: sticky header, small uppercase muted header text, row hover tint, rounded border. Server-side pagination, sorting and filtering through Inertia; never load all rows.
- URL-synced state: page, sort, filters. Column visibility persisted per user; selection and action columns are not hideable. Density toggle (comfortable / compact).
- Toolbar: debounced search (no Search button), filter selects, "Clear filters" when active, result count.
- Sortable headers show an icon and set `aria-sort`. Tables have an accessible name or caption. Numbers right-aligned. Dates and times in Africa/Dar_es_Salaam.
- Below `md`: render a card/list view for primary tables (teachers use phones). Horizontal scroll with a fixed first column is only for true data grids (marks entry).
- On refetch (filter, sort, page) keep previous rows visible with a subtle busy indicator. Skeleton rows matching the real columns for the initial load only.
- People cells: initials avatar, name, email or role underneath (muted). Status: `Badge` pill with icon and text.
- Row actions: one visible text/icon+text button; two related actions in a `ButtonGroup` (with `role="group"` and an `aria-label`); three or more in a "more" `DropdownMenu`. Destructive last, after a separator, destructive colour, opens an `AlertDialog`. Never four disconnected icon buttons.
- Bulk bar: count, allowed actions, clear selection; destructive bulk actions show the count and consequence.
- Empty state: `Empty` with icon, why it is empty, next action. Filtered empty offers "Clear filters". Empty is not an error: no destructive colour.

## 6. Forms
- `Field` layout: label above, helper text, input, error below. Required fields marked. Long forms in titled sections.
- Errors inline under the field with icon, in plain language ("Enter a phone number with 10 digits"). Long forms also get an error summary at the top linking to each field. Focus the first invalid field. Keep what the user typed after any error, including a server error.
- Validate on blur and on submit, not per keystroke.
- Submit button: spinner inside, disabled while `processing`, label changes ("Saving…"). Long forms have a sticky save bar.
- Unsaved changes: `AlertDialog` before leaving or closing a dirty dialog/sheet, never the browser prompt.

## 7. Dialog, sheet or page
- `Dialog`: confirm, or an edit with up to 3 fields. `Sheet`: detail or an edit with more fields (list stays visible). Full page: create flows and anything with sections.
- `DialogTitle` required, plus description. Radix traps focus and restores it to the trigger; do not reimplement.
- Mobile: a long `Sheet` is full height; scrollable body with a sticky footer so the primary action never scrolls out of reach.
- `AlertDialog` for destructive actions: names the item and consequence, buttons say the outcome ("Deactivate" / "Keep active"), focus on the safe button, destructive variant on the destructive one.

## 8. Feedback and notifications
- Toast (`sonner`, 3 to 5 s, one line) for a completed action: "Subject created." Polite for success, assertive for errors. Maximum 3 visible, dedupe, pause on hover/focus, at most one action (Undo when reversible).
- Errors that need action stay on screen as an inline `Alert`. Validation errors never in a toast.
- Confirm only hard-to-reverse actions; prefer Undo for reversible ones. Do not train click-through on trivial actions. Type-to-confirm only for rare irreversible bulk actions.
- Notification centre (built when the first async module needs it, Phase 4 PDFs or Phase 11 messaging; design it then, do not build it in the UI foundation task): persistent items for finished imports, PDF batches, failed dispatches, approvals waiting; unread badge; deep link to the record or job. "Job started" and "job finished" are separate events; never rely on the user staying on the page.

## 9. Loading
- Under 1 s: nothing extra. 1 to 10 s: skeleton for page/table regions, spinner for a card or button. Skeletons show the real layout, are `aria-hidden`, and the region has `aria-busy="true"` plus a short `role="status"` message ("Loading students").
- Over 10 s or a queued job (imports, PDFs, SMS): status panel with real counts ("Validated 120 of 300 rows"), last updated, what happens next, "you may leave and come back", retry/cancel where sensible. Poll the status.
- Skeleton for initial load only; keep previous data on refetch. Never a full-page spinner for a table filter. Inertia progress bar for page transitions; deferred props always have a skeleton fallback. No layout shift when content replaces skeletons. Respect `prefers-reduced-motion`.
- Optimistic update with rollback for low-risk toggles (activate, permission switch). Never for fees, marks or irreversible actions.

## 10. Global errors
- Pages for 403, 404, 419, 500: plain language, "Go back" or "Try again", and a support reference. Offline/network banner on transport failure. Error copy says the problem and the fix.

## 11. Archive, not delete
- Staff, students and anything with history are deactivated or archived, never hard-deleted. The UI says "Deactivate" or "Archive", and "Delete" only where truly permanent. Archived records can be restored.
- Destructive actions also live in a Danger zone on the detail page. If another admin changed the record meanwhile, show "This record changed since you opened it" and let the user review.

## 12. Profiles
Header card: avatar (initials fallback), name, role pills, status pill, key contacts. URL-based tabs, staff: Overview, Access (effective permissions with source badges), Activity (audit timeline: who, what, when), Danger zone (deactivate, reset password, revoke sessions). Student and parent profiles get their own variant (enrolment, attendance, fees, reports, contacts), not staff tabs. Edit through a `Sheet` or edit page, Save and Cancel together. Fields the viewer may not see are hidden, not greyed out.

## 13. Import screens
Stepper: Upload, Map, Check, Review, Import, Result.
- Upload: keyboard-operable file input is the primary path, drag-and-drop an enhancement. Show accepted type and size, link to the template.
- Map (only for free-form CSV/XLSX): source column to target field with a sample preview. Skip when the template is fixed.
- Check: progress panel with real counts while the queued job runs.
- Review: summary cards (new, updated, skipped, errors); duplicate policy (skip, update, error) chosen before commit; error table (row, column, plain reason) with "Download error report". State per import type whether it is all-or-nothing or "import valid rows and report failures".
- Import: the button states the count ("Import 120 students") and is disabled while blocking errors exist. Re-submitting the same file must not duplicate records (idempotent). A finished batch can be rolled back as a whole (required for students, staff and marks; the audit service logs it).
- Result: counts, links to the imported records and the error report, what to do next. The user may leave; the status page can be reopened.

## 14. Roles and permissions screens (14 roles, 70+ permissions, more later)
- Master-detail: role list left (search, count badge, selected role in the URL; a select on mobile), permissions right grouped by module in collapsible groups with sticky group headers, "select all in group" with an indeterminate state, a "changed only" filter, and a search over label, description and key. One switch row per permission with a human label and one-line description.
- Locked states are explained inline, not only in a tooltip ("Pinned: only super admin can grant this", "Inherited from role"). Sensitive permissions carry a badge and need confirmation.
- Unsaved-changes bar: "3 changes", Save, Discard and a diff list. Reason field appears only once a change needs it. Sticky on mobile. No auto-save.
- Effective-access preview before saving: "This person will be able to: …".
- "Copy permissions from <role>" as a dialog, not 70 manual toggles.
- Per-person view: source badge on each permission (Role default, Extra grant, Revoked) as text plus icon.
- No matrix on mobile. A wide-screen "compare roles" matrix is allowed as a secondary view only.

## 15. Accessibility and copy
Visible focus ring token, full keyboard use, label on every input, contrast AA, skip link kept, `prefers-reduced-motion` respected. Sentence case, verbs on buttons ("Add staff member"), short plain sentences. Power-user speed-ups (command palette with shadcn `Command`, saved views, shortcuts) are optional and never the only route.

## 16. Definition of done for UI work
1. Loading, empty, error and success states all exist and were exercised.
2. 375 px: no horizontal page scroll except data grids, targets 44 px, mobile fallback for primary tables.
3. Keyboard-only pass: tab order, dialog focus trap, Escape closes, focus returns to trigger.
4. 200% browser zoom pass.
5. axe: automated where the test stack allows it, otherwise a documented axe DevTools pass by the human.
6. Screen-reader check that loading and toasts are announced; reduced-motion check.
7. Table and tab state survive refresh and back/forward.
8. A manual-check list for the human (click path and expected result), because the agent cannot take screenshots.
9. `npm run lint:check`, `npm run types` and `npm run build` pass.
10. UI conformance: the page uses the shared components in section 19 instead of hand-built cards, headers, filters or row buttons, and follows sections 17 and 18 (flat cards, near-white page, icon buttons). Any new look rule goes into this skill first.

## 17. Look and spacing (owner decision 2026-12-28, Preskool-style, flat)
Measured spec: findings file `preskool-design-spec-2026-12-28.md` (project files). Layout ideas only, never their code, icons or images.
- Flat: cards use a 1px border and `rounded-xl`, never a box shadow. Brand red stays an accent (buttons, active menu, tinted tiles).
- Page title 24px on phones, 32px bold from `sm`. Cards 24px apart, content padding 16px on phones and 24px above.
- `IconTile`: 40px rounded square with a pale brand tint, holding an icon, initials or a count. `StatCard` uses it.
- List pages: `PageHeader` with actions on the right, then a KPI strip, then one card with search, filters and quick chips with counts ("Clear all" when active), then the table.
- Home pages: year and term strip (read-only text), one card per item with `IconTile`, counts from the database only, never invented numbers.
- Status chips stay pale with an icon and text; never the solid primary red.

## 18. Buttons (measured on the reference demo)
- Every text button has a leading lucide icon (16px, 8px gap): Add = CirclePlus, Save = Save, Cancel = X, Export = Download, Edit = Pencil, View = Eye. Icon-only buttons need an aria-label and a tooltip.
- Height 40px (44px on touch), 14px medium text, 10px radius. One primary (filled brand) per view; everything else outline or ghost.
- Row actions are ghost icon buttons (View, Edit) plus a "More" menu with Delete last (`IconRowActions`).
- Page and card backgrounds follow section 17: near-white page, white cards, 1px soft border, no shadows.

## 19. Shared components (reuse; do not rebuild; names and paths are stable)
All in `resources/js/components/` unless noted.
- `page-header.tsx` (`PageHeader`): title, one-line description, actions on the right; breadcrumbs render under the title. Every page.
- `stat-card.tsx` (`StatCard`): KPI card with tinted icon circle, big value, label and a note. Real numbers only; use a dash when unknown.
- `icon-tile.tsx` (`IconTile`): 40px tinted square for an icon, initials or a count (class tile, section card).
- `list-card.tsx` (`ListCard`): one white card holding the toolbar, quick chips, table and footer of a list page.
- `quick-chips.tsx` (`QuickChips`): the "Quick" status chips with live counts; selected chip is a pale brand tint.
- `filter-bar.tsx` (`FilterBar`): filter selects with "Clear filters" and a result count, for lists without search; `toolbar.tsx` when there is a search box.
- `filter-popover.tsx` (`FilterPopover`), `column-menu.tsx`, `sort-menu.tsx`, `view-toggle.tsx`: Filters panel with Apply and Reset, Columns show/hide, Sort, table or card view.
- `assessment/jump-to-pupil.tsx` (`JumpToPupil`, logic in `lib/jump-to-pupil.ts`): phones only, a sticky search under the top bar for any long pupil list; pass `{id, name, admission_number}` and scroll to the card yourself. On a phone, a long data-entry page folds its filters into one line with a Change button and puts rarely used buttons in a more-actions menu (marks, CPA and skills all do this; copy `marks/index.tsx` for the pattern).
- `assessment/rating-pills.tsx` (`RatingPills`, `RatingPillsLegend`; helpers in `lib/rating-pills.ts`): one-tap level pills for rating scales (CPA, skills) instead of a dropdown. Shown lowest to highest, short label plus full name, 44 px, radio group where arrow keys only move focus and Space or Enter picks (moving never saves), pale tints plus a mark (never solid red, never colour alone). Display order only: the saved id is always the option's own id.
- `data-table/data-table.tsx` (`DataTable`, pass `flush` inside a `ListCard`): every table. Body cells are called straight from the page's `columns` (never through the table library's FlexRender): a changing cell function would remount every cell on each page update, reloading avatar photos and using up the one-time validation errors of a form on the same page (guarded by `data-table.test.ts`). `data-table/icon-row-actions.tsx` (`IconRowActions`): view and edit icon buttons with tooltips plus a "More" menu, Delete last. `data-table/row-actions.tsx` (`RowActions`): the same from a list of labelled actions.
- `teaching/assign-dialog.tsx` (`AssignDialog`, figures in `lib/teaching-kpis.ts`): the "Assign / Enrol" button with a leading icon that opens the same form in a pop-up (class staff, teacher assignments, optional subjects). The page closes it only on success; a refused save shows its rule message INSIDE the pop-up (`ActionError` at the top of the form) and the page-level alert is hidden while it is open. Focus returns to the button on close. Number cards on those pages come from the rows already on the page (distinct teachers, subjects, pupils); unknown shows a dash.
- `ui/multi-select.tsx` (`MultiSelect`, logic in `lib/multi-select.ts`): pick several options from a searchable list (shadcn ships none; this is Command + Checkbox + Badge + Button, no new package). The list opens in the page flow, NOT as a floating layer, because a floating list loses focus inside a pop-up form; it stays open while you tick, each pick is a chip with a remove button, options may carry a `group` (heading plus Select all) and `locked` (already taken, ticked, cannot change). Rows are 36 px, 44 px on phones. Send `pairs` or `subject_ids` to the server; the server judges every item again.
- `teaching/assign-by-teacher.tsx` (`AssignByTeacher`): the "Assign by teacher" pop-up on the Teacher assignments overview. One teacher, any number of groups (classes plus the subjects taught in all of them), one merged list of pairs saved together; a group only offers the subjects of the sections of its classes; the list shows existing pairs as skipped and lets you leave a pair out; admin and super admin may mix primary and secondary in one save.
- `class-overview.tsx` (`ClassOverview`, count figures in `lib/overview-counts.ts`): the all-classes page shared by Class staff, Teacher assignments and Optional subjects. Pass `count={{ field, header, card: { label, hint, kind } }}` for a count column plus a third number card (`none` = classes with nothing yet, `total` = the sum); the server sends the count with the class list in one query (`withCount`, current academic year), never one query per class.
- `ui/button.tsx` busy state: pass `loading={processing}` (optionally `loadingText="Creating…"`, `succeeded={recentlySuccessful}`, `successText`) to any `Button` that starts work. It is disabled at once, turns white with the swaying crest and the busy words after 300 ms (dark and destructive keep their colour), shows a check and "Saved" when `succeeded`, never shrinks, and announces itself in a hidden `role="status"` region. Without these props nothing changes. Use `variant="dark"` for Send and Publish. Phases and timings live in `lib/button-phase.ts`.
- `crest-mark.tsx` (`CrestMark`) and `inline-spinner.tsx`: the school crest (the owner's own artwork, never redraw it) as a decorative mark; `animated` sways the torch flame and stops under reduced motion. `InlineSpinner` is the crest plus visible words.
- `sticky-table.tsx` (`StickyTable`, rules in `lib/table-fit.ts`): every plain (non-DataTable) table uses it so the column names stay in view. Columns fit: the page scrolls and the header sticks under the top bar (`top-16`). Too wide: the table scrolls in its own box (`max-h-[calc(100vh-10rem)]`, both ways) with the header stuck to the top of that box. `DataTable` follows the same two rules. Never wrap a table in `overflow-x-auto` or `overflow-hidden` (that kills the sticky header) and never use the bare `<Table>` on a page: use `StickyTable` or `DataTable`. The daily entry grids (marks, CPA, absences) follow the same two rules through `useTableFits` + `tableBoxClass` + `gridHeaderClass` (header one layer higher, `z-20`, so the pinned pupil-name column slides under it). Exception kept on purpose: the import preview (its own 70vh scroll box).
- `long-job-notice.tsx` (`LongJobNotice`, words in `lib/long-job.ts`): for work that runs in the background (import checking and committing, My exports): the crest breathes slowly (2.4 s cycle, still for reduced motion) beside what is happening; a real figure when the job has reported one ("123 rows processed so far."), otherwise an unfilled bar and "This can take a minute." Used by `ImportStatusPanel` and the My exports banner. Not used on report card runs or Report cards pages (Phase 4 area) or on the daily entry pages.
- `start-screen.tsx` (`StartScreen`, rules in `lib/start-screen.ts`): mounted once in `AppSidebarLayout` (staff only; never the login or portal pages). After sign-in the crest, "myAMIS" and a welcome sentence fill the screen for 1.8 s (1 s still for reduced motion), then fade; a click or key skips it. The tab remembers who it was shown to (sessionStorage `myamis-start-shown`), so it never shows on page changes or reloads; Log out forgets it. Never on the daily entry pages (same list as the page loader). Kill switch: `START_SCREEN_ENABLED`.
- Sidebar (`nav-main.tsx`): the current page is a pale red box with a red icon and text plus a 3 px red edge bar (`ActiveBar`, outside the button so its rounded edge cannot cut it); the folded rail gives every item a full 40 px centered box (`MENU_BUTTON_CLASS`) and the rail is 3.5rem wide. Never size a tile larger than the button's content box. Current link has `aria-current="page"`. New menu items reuse `NavIcon`; do not restyle the active state elsewhere.
- `page-loader.tsx` (`PageLoader`, rules in `lib/page-loader.ts`): mounted once in `AppSidebarLayout`. A slow page change (over 1.5 s) shows the crest and a sentence over the content (menu and top bar stay clickable; "Still working…" after 8 s); the thin red line shows after 250 ms (Inertia progress delay). It reacts only to plain GET changes from one page to another: never form posts, same-page filters or paging, partial reloads, polling, hover prefetch or background requests, and never on or towards the daily entry pages (marks, absences, CPA, skills, comments, corrections, releases, attendance register: list in `NEVER_PREFIXES`). Add a new daily entry page to that list. Kill switch: `PAGE_LOADER_ENABLED`.
- `app-logo.tsx` (`AppLogo`): the system mark "myAMIS" with the crest. The name myAMIS is for what people see in the web app only; emails and PDFs keep AMIS and the school name.
- `dashboard/teacher-dashboard.tsx` (`TeacherDashboard`): the role dashboard pattern: greeting card with role chips and quick actions the role may use, `StatCard` strip, "My classes" cards with progress bars, a To do list and a ring. Every number is computed server side by the same rules as the grid it links to (`Core\Support\TeacherDashboard`); a missing number shows a dash, never 0%. Load it deferred with a skeleton. New role dashboards (parent) copy this shape.
- `dashboard/leaders-dashboard.tsx` (`LeadersDashboard`) and `dashboard/todo-list.tsx` (`TodoList`, shared): the admin, heads and deputies dashboard. Same shape as the teacher one, with a scope line, "Students by section" bars and a five-day attendance strip. Numbers come from `Core\Support\LeadersDashboard`, which reuses each linked page's own scope code; a card the role may not use is hidden, a missing number is a dash.
- `form/file-field.tsx` (`FileField`): multi-file input for uploads: labelled, a limits line from the server (types, count, MB), a remove button per file (saved files too), the error next to the field. Used by the homework form.
- `planning-text.tsx` (`PlanningText`): plain text with escaped bullets for lines starting with `*` or `-`; use it to show teacher-typed notes, never `dangerouslySetInnerHTML`.
- `status-pill.tsx` (`StatusPill`): pale status chip with icon and text.
- `progress-ring.tsx` (`ProgressRing`): a real percentage, e.g. attendance or results.
- `empty-state.tsx`, `skeletons.tsx`, `confirm-dialog.tsx`, `action-error.tsx`: empty, loading, confirm and error states.
- `form/` (`FormPage`, `FormActions`, fields): every form page, inside a white card. Update `docs/ui-redesign-status.md` when a module's pages move to this pattern.

## 20. Class run screens (a queued job over many rows, e.g. report card batches)
Pattern built in 4c (`components/reports/class-run.tsx`); reuse it for the next batch screen (dispatch, bulk SMS).
- Order: read-only gate `Alert` when the action is closed (with the admin's way to open it), KPI strip of real counts, inline `ActionError` for refusals, a "Latest run" card, then one `ListCard` holding the toolbar, quick chips with counts and the per-row `DataTable` (skeleton on first load, mobile cards below `md`).
- Toolbar: one primary (the start action), the rest outline with a leading icon: Retry failed, Download, Whole section (leaders only, `ConfirmDialog`). A disabled button always has its reason in helper text under the toolbar (`aria-describedby`).
- Latest run card: `StatusPill`, `Progress` with a real percent, `role="status"` line with counts and "last updated", "you may leave and come back", a destructive `Alert` with "Try again" when the run stopped, and a plain note when the download expired. Poll with `router.reload({ only: [...] })` every 3 s only while the run is queued or running.
- Row state is a `StatusPill` (icon plus text): No card, Generating, Ready, Draft, Failed. A failed row shows a plain sentence from a code, never an exception.
- Admin-only fields (a reason typed by an admin) are sent only to admins and shown as text, never in a toast or an audit row.

## 21. Sign-in pages
All sign-in style pages render inside `layouts/auth/auth-simple-layout.tsx` (form left, rounded school photo with a short note on the right on large screens, a photo banner above the form on phones). Use `AuthLayout` and do not build a page with its own outer layout. Passwords use `components/password-input.tsx`. Photos: only the school building photo in `resources/images/school-building.jpg`; no pupils or staff without the school's approval.

## 22. Showing results to staff
Never show an overall average, rank or comment for a pupil: no report card layout prints one. Staff-facing result cards read through `Assessment\Support\StudentLatestResults` (released, not withdrawn, latest version, subject + mark + grade only, section scope from `ResultSnapshotPolicy::staffSectionIds`). Parents only ever read through `ParentResults`.

## 23. Roles screens (delegated roles)
- Roles list `/roles` (`pages/identity/roles/index.tsx`): KPI strip, one `ListCard` with search and quick chips (All, Custom, Built in, Nobody holds), `StickyTable`, icon row actions (Edit role, Edit permissions, Copy as new role, Delete role last). A role the viewer stands above is the only kind listed; the people count comes from the server and is never guessed.
- Create and edit `/roles/create`, `/roles/{role}/edit` (`pages/identity/roles/form.tsx`): name and level, "who may hand this role out" switch, permissions by area with the shared `PermissionGroup`, `lockReason` and `CopyFromRoleDialog`, reason box, Save. Saving asks for the password: the draft is kept in the browser session (`lib/role-draft.ts`) and is cleared only once the list page is shown (a redirect to the password page also counts as a successful visit, so never clear on `onSuccess` alone).
- Wording comes from `lib/role-levels.ts` (levels Owner/Admin/Head/Deputy/Leader/Staff/Parent, Staff or Leader for custom roles, "N people hold this role. Move them first."). Delete is a `ConfirmDialog` with a reason; it is switched off while anyone holds the role.
- Manager access panel (`components/identity/user-permissions-panel.tsx`, on the staff profile): heads and deputies see it for staff strictly below them in their own sections, admins for everyone below admin. Every Grant, Revoke and Reset opens a `ConfirmDialog` that says in one sentence what the person can do afterwards (`lib/permission-preview.ts`: `previewChange`, `resetSentence`). A switch that is off shows the SERVER's words (`permissionRefusals` from `Identity\Support\PermissionRefusals`, shown with `RefusalNote`), never only the client guess. For a head or deputy target a leader sees a one-line note instead of the panel (`permissionPanelNote`: "Only an admin changes a deputy's extra permissions."). Never loosen these in the page: the Actions and `UserPolicy::managePermissions` decide.
- Sections card (`components/identity/user-sections-card.tsx`, staff profile, under Change roles): one checkbox row per section (whole row is the 44 px tap target), built from `sectionsCard` sent by `Identity\Support\SectionsCard`. The server says which sections cannot be ticked and why (`disabled`: outside your sections or not allowed for this role; `locked`: a manager may not take a section away while the person still has class staff or this year's subject assignments there, with the count), and gives an admin only a `warnings` line. Save opens a ConfirmDialog with the real consequence (`lib/section-preview.ts`: "will start to see students, classes and marks in: X"). A manager meeting a person who also works in sections they do not look after sees `sectionsNote` instead of the card ("Only an admin changes the sections of someone who also works in sections you do not look after."). Never tick or untick on the client what the server refuses.
