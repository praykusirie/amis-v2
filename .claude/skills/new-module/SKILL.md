---
name: new-module
description: Scaffold a new feature module or entity the AMIS way (migration, model, factory, policy, Form Requests, Action, controller, Inertia pages, tests). Use when adding a new table or CRUD feature.
---
# New module or entity

## Module convention (established task 1.1)

- **Autoload**: `"App\\": "app/"` already covers `App\Modules\<Module>\...`. No composer.json change needed.
- **Service provider**: each module has `app/Modules/<Module>/<Module>ServiceProvider.php`. Register it in
  `bootstrap/providers.php`. Call `$this->loadRoutesFrom(__DIR__.'/routes.php')` and
  `Gate::policy(Model::class, Policy::class)` in `boot()`.
- **Routes**: `app/Modules/<Module>/routes.php`, wrapped in
  `Route::middleware(['web', 'auth', 'verified'])`. The explicit `web` group is required because routes
  loaded outside `routes/web.php` don't inherit it automatically.
- **Migrations**: `database/migrations/` standard. Larastan and `make:migration` work without config changes.
- **Factories**: `app/Modules/<Module>/Factories/` with namespace `App\Modules\<Module>\Factories\`.
  Each model overrides `newFactory()` and adds `/** @use HasFactory<ModelFactory> */` for Larastan.
- **Seeders**: `database/seeders/` standard. No new seeder in skeleton tasks.
- **Permissions** (task 2.1 shipped): Policy methods call `$user->can('module.ability')`. Never `Gate::define`.
  Tests create real permissions with `Permission::firstOrCreate(['name' => 'ability.name'])` + `$user->givePermissionTo(...)`,
  or seed a role and call `$user->assignRole('role_name')`.
  Call `app(PermissionRegistrar::class)->forgetCachedPermissions()` in `setUp()` and after each permission change.
- **Input trimming**: Laravel's `TrimStrings` middleware (web stack default) trims all string input before
  validation. Do not override `validated()` in Form Requests to trim; calling `validated('key')` on an
  overridden method returns a scalar, breaking any array access on the result.

1. Confirm the task in docs/03-plan.md and the table design in docs/02-design.md. If the design is
   missing something, stop and ask.
2. Create under `app/Modules/<Module>/`:
   - Migration in `database/migrations/`: foreign keys with `constrained()`, indexes on filter columns,
     `academic_year_id`/`term_id` not text.
   - Model: `$fillable`, casts, relationships. Add `/** @use HasFactory<ModelFactory> */` and override
     `newFactory()` to point at the module factory.
   - Factory in `app/Modules/<Module>/Factories/` — realistic fake data, never real names from the legacy DB.
   - Policy: viewAny, view, create, update, delete; use permissions and section scope.
   - Form Requests only for routes that exist (add the update request together with the update route).
   - Action classes for anything beyond simple CRUD.
   - Controller: thin, `authorize` via `AuthorizesRequests` trait, returns `Inertia::render`.
   - Routes in `app/Modules/<Module>/routes.php`, inside `['web', 'auth', 'verified']` middleware.
   - `<Module>ServiceProvider.php` wiring routes and policy; registered in `bootstrap/providers.php`.
3. Add Inertia page types to `resources/js/types/index.ts`. Reuse existing components in
   `resources/js/components/ui`. If a new shadcn component is needed, ask first: the CLI can add npm
   dependencies, and CLAUDE.md forbids adding packages without approval. Never use `@latest`.
   Pages in `resources/js/pages/<module>/` using shadcn/ui components: Index (table with search,
   filters, pagination, empty state), Form (create/edit with inline errors), Show if needed.
4. Tests in `tests/Feature/<Module>/`: CRUD happy path, validation, 403 for a user without permission,
   section-scope isolation.
5. Run `php artisan test --filter=<Module>`, `vendor/bin/pint --dirty`, `npm run lint`, `npm run types`.
   Run `npm run build` before the full test suite — Vite manifest must include the new page or the
   happy-path test (which triggers a full page load) will 500.
6. Tick the task in docs/03-plan.md. Commit.
