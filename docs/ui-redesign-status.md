# UI redesign status

Mirror of the project memory file `ui-redesign-program`. Update both whenever a step finishes.

Direction: Preskool-style layout in our brand red, flat (1px borders, no box shadows). Page background is near white (`#fbfaf9`), cards and the sidebar are white, tables and list toolbars sit inside one card, KPI cards use tinted circle icons. Rules: year and term are automatic, status chips are pale, no invented numbers, follow the `amis-ui-standards` skill. Go-live is 4 Jan 2027, so UI work is done in small PRs that must not delay report cards.

| Module | Chosen option | PRs | State |
|---|---|---|---|
| School Setup | Option 3 home, option 1 lists, blended concept approved 2026-12-28 | #112 | Home page, tokens, KPI card, breadcrumbs under title, sidebar icon tiles, quick chips, list card and progress ring are built. Next: PR 2 list pages (Classes, Sections, Year groups, Academic years). |
| Students, Attendance, Marks, Report cards, Parent dashboard | not started | | |

Open decisions: (1) a popover package for the Filters panel (needs `@radix-ui/react-popover`, not installed; until approved the Filters panel opens as a side sheet), (2) a chart package (`recharts`) for dashboards; until approved we use progress rings and bar rows.
