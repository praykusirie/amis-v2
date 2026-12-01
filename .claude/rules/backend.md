---
paths: ["app/**/*.php", "database/**/*.php", "routes/**/*.php"]
---
# Backend rules
- Controllers thin; Form Requests validate; Policies authorize; Actions hold logic.
- Eloquent relationships and eager loading; no queries inside loops.
- Wrap multi-table writes in `DB::transaction`.
- Money as integer cents (TZS has no decimals in practice, still store integers).
- Dates in UTC in the database, Africa/Dar_es_Salaam in the UI.
- Audit-log changes to marks, reports, students, fees and permissions via the audit service.
- Jobs for PDF, email, SMS, imports; jobs must be idempotent and retry-safe.
