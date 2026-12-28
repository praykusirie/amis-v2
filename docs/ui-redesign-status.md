# UI redesign status

Mirror of the project memory file `ui-redesign-program`. Update both whenever a step finishes.

Direction (changed 2026-12-28): the owner dropped the Notion look as too plain. Now a Preskool-style look (KPI strip, filter card with quick chips, tinted icon tiles, master-detail) in our brand red, flat with 1px borders and NO box shadows. Layout concepts from a reference demo (page header with breadcrumb and actions, stat strip, filter chips with counts, master-detail). Our colours (red `#c8251a`, warm background, Inter) and rules stay: year and term are automatic, status chips are pale, no invented numbers, follow the `amis-ui-standards` skill. Go-live is 4 Jan 2027, so UI work is done in small PRs that must not delay report cards.

| Module | Chosen option | PRs | State |
|---|---|---|---|
| School Setup (sections, year groups, classes, academic years and terms, school profile) | Option 3 for School Setup home, option 1 for list pages (chosen 2026-12-28) | none yet | Chosen, build plan awaiting owner approval. Notion options were dropped; Preskool-style, flat, no shadows, brand red. |
| Students, Attendance, Marks, Report cards, Parent dashboard | not started | | |

Design spec from a measured study of the reference demo: /mnt/project-files/findings/preskool-design-spec-2026-12-28.md (fonts, sizes, spacing, header, breadcrumb, cards, tables, six page patterns). Next: owner approves the build plan (PR 1 shared pieces and School Setup home, PR 2 list pages), then build.
