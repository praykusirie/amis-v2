---
paths: ["app/**/*.php", "database/**/*.php", "routes/**/*.php"]
---
# Backend rules
- Do not put business logic, authorization or inline validation in controllers. Form Requests validate, Policies authorize, Actions hold logic.
- Do not authorize in an Action with hand-written `hasRole` checks. Its first statement re-checks the Policy: `Gate::forUser($actor)->authorize(...)`. A permission check must test the permission, not only the role.
- Do not run queries inside loops or lazy-load relations in a loop. Eager load.
- Do not do state checks or take row locks outside `DB::transaction`, and do not write several tables outside one.
- Money as integer cents (TZS has no decimals in practice, still store integers).
- Dates in UTC in the database, Africa/Dar_es_Salaam in the UI.
- Do not change marks, reports, students, fees or permissions without an audit-service call, and do not put secrets in audit payloads.
- Do not run PDF, email, SMS or import work inside a request: use jobs, idempotent and retry-safe. Do not write a status the enum column lacks; every terminal status a job writes needs a test that commits through it.
- Do not make a permission grantable per person before listing every route that checks it and what it allows against admins and leaders. A rule written against role names (2FA, admin/leader shields) must be re-asked for the same power arriving as a direct grant.
