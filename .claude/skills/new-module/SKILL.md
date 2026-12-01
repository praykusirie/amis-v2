---
name: new-module
description: Scaffold a new feature module or entity the AMIS way (migration, model, factory, policy, Form Requests, Action, controller, Inertia pages, tests). Use when adding a new table or CRUD feature.
---
# New module or entity

1. Confirm the task in docs/03-plan.md and the table design in docs/02-design.md. If the design is
   missing something, stop and ask.
2. Create under `app/Modules/<Module>/`:
   - Migration: foreign keys with `constrained()`, indexes on filter columns, `academic_year_id`/`term_id` not text.
   - Model: `$fillable`, casts, relationships, `HasFactory`.
   - Factory with realistic fake data (never real names from the legacy DB).
   - Policy: viewAny, view, create, update, delete; use permissions and section scope.
   - Form Requests for store/update.
   - Action classes for anything beyond simple CRUD.
   - Controller: thin, `authorize`, returns `Inertia::render`.
   - Routes in the module's routes file, inside `auth` + `verified` middleware.
3. Pages in `resources/js/pages/<module>/` using shadcn/ui components: Index (table with search,
   filters, pagination, empty state), Form (create/edit with inline errors), Show if needed.
4. Tests in `tests/Feature/<Module>/`: CRUD happy path, validation, 403 for a user without permission,
   section-scope isolation.
5. Run `php artisan test --filter=<Module>`, `vendor/bin/pint --dirty`, `npm run lint`, `npm run types`.
6. Tick the task in docs/03-plan.md. Commit.
