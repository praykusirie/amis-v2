# UI redesign status

Mirror of the project memory file `ui-redesign-program`. Update both whenever a step finishes.

Direction (changed 2026-12-28): the owner dropped the Notion look as too plain. Now a Preskool-style look (KPI strip, filter card with quick chips, tinted icon tiles, master-detail) in our brand red, flat with 1px borders and NO box shadows. Layout concepts from a reference demo (page header with breadcrumb and actions, stat strip, filter chips with counts, master-detail). Our colours (red `#c8251a`, warm background, Inter) and rules stay: year and term are automatic, status chips are pale, no invented numbers, follow the `amis-ui-standards` skill. Go-live is 4 Jan 2027, so UI work is done in small PRs that must not delay report cards.

| Module | Chosen option | PRs | State |
|---|---|---|---|
| School Setup (sections, year groups, classes, academic years and terms, school profile) | Option 3 home, option 1 lists (chosen 2026-12-28) | #112 (home page and flat style, CI running) | Step 1 built: /school-setup home. Next: PR 2 list pages (Classes first, then Sections, Year groups, Academic years). |
| Students, Attendance, Marks, Report cards, Parent dashboard | not started | | |

Design spec from a measured study of the reference demo: /mnt/project-files/findings/preskool-design-spec-2026-12-28.md (fonts, sizes, spacing, header, breadcrumb, cards, tables, six page patterns). Next: PR 2 list pages after #112 is merged.
