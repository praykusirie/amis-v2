# Guardians (Task 1.5) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a `guardians` table (with `guardian_student` pivot) to the Identity module; let staff link/unlink guardians to students, detect duplicates by normalised phone/email, and show siblings on the student page.

**Architecture:** Guardian lives in `app/Modules/Identity` (design §2 says "Identity: users, roles, guardians"). The pivot `guardian_student` ties it to `students` (Core). A `GuardianMatcher` service normalises Tanzania +255 phone numbers and lower-case emails, then looks for existing guardians before creating a new one. Confirmation of a suggested match is a separate API call — never auto-merge. The student `show` page gains two new tabs: Guardians and Siblings.

**Tech Stack:** Laravel 12, Pest, Inertia + React + TypeScript, shadcn/ui, spatie/laravel-permission.

**Spec:** pasted requirements R9–R14 (task 1.5 from the conversation), `docs/02-design.md` §2–§5, `docs/03-plan.md`.

## Approved amendments (2026-12-08)

1. **`phone_e164` column**: `guardians` stores `phone` as given by the user AND `phone_e164` (normalised, for matching).
2. **`created_by` FK**: `guardians.created_by` (nullable FK → users). An unlinked guardian (no students) is visible/editable only by its creator or `super_admin`/`admin`. Creator must link immediately.
3. **`guardians.view` roles**: `subject_teacher` removed — class assignments don't exist until task 1.6.
4. **`guardians.manage` roles**: `super_admin`, `admin`, `head_of_primary`, `head_of_secondary`, `deputy_lower_secondary`, `deputy_upper_secondary`, `admission_officer`, `accountant`. Heads and deputies scoped to their sections.
5. **R11a response (Inertia)**: match suggestion returns `redirect()->back()->withErrors([...])->with('guardian_match', [...])`. Page shows "Link this guardian instead?". `confirm_match_id` skips the check.
6. **Permission tests**: R13b and R13c each need a test asserting the exact role array for the permission key.
7. **Search escaping**: escape `%`, `_`, `\` before LIKE in `GuardianStudentController::search`.
8. **v1 `parents.*` note**: v1's `parents.manage` was for portal accounts (`parent_accounts`). `guardians.*` is a new, separate key.

## Global Constraints

- MariaDB 10.11 — no MySQL-only features; use `unsignedBigInteger` FKs with `cascadeOnDelete` where appropriate.
- `$fillable` on every model; never `$guarded = []`.
- Every controller action authorized through a Policy or Gate; UI hiding is not security.
- Every request validated with a Form Request.
- `DB::transaction` for multi-table writes.
- Audit all guardian and link changes with `AuditService::log`.
- Permissions: `guardians.view`, `guardians.manage` — no new permission strings beyond these two.
- Phone stored as given; `phone_e164` stores normalised form; `GuardianMatcher::findMatches` queries `phone_e164`. Email stored lowercase.
- Never auto-merge a matched guardian; require staff to confirm via `confirm_match_id`.
- Out of scope: CSV import, parent login/portal, health, SEN, fees.

## v1 Cross-check Table

Citations read from `docs/legacy/v1_schema_structure_only.sql`.

| v1 artifact | v1 lines | v2 mapping |
|---|---|---|
| `tbl_guardians` (per-student rows) | 801–820 | `guardians` (deduplicated) + `guardian_student` pivot |
| `parent_accounts` | 432–448 | future `users` with role `parent` (Phase 7, out of scope); v1 `parents.*` permission = portal accounts, not same as `guardians.*` |
| `parent_student_relations` | 450–457 | `guardian_student` pivot |
| `tbl_guardians.preferred_channel` | 810 | kept verbatim as enum('sms','whatsapp','email') default 'sms' |
| `tbl_guardians.receive_reports`, `is_primary` | 812–813 | moved to pivot; also defaults on guardian row |
| `tbl_guardians.address`, `occupation`, `notes` | 814–816 | kept on `guardians` |
| `students.parent_1_name/phone/email` | 632–634 (in `students` table) | replaced by `guardians` rows via pivot |

## Review Focus

- **Two guardians same phone, different email**: normalised phone match triggers suggestion; staff may still create a second guardian if they decline — test that the second guardian is a fresh row, not a merge.
- **Tanzania local format → +255**: `0712345678` → `+255712345678`; already-international `+255…` unchanged; non-Tanzania numbers stored as-is — test each of the three inputs.
- **A student's two parents (primary + secondary)**: both are linked with `is_primary` values correctly set; changing one to primary does not auto-flip the other — test that two primaries can coexist (the spec says "require staff to confirm", not "enforce one primary").
- **Sibling query across sections**: a student in Primary whose guardian also has a child in IGCSE appears in siblings — test cross-section.
- **Teachers see only their class's guardians**: a `homeroom_teacher` with `guardians.view` can call the guardian search/index but only for students in their assigned class — test the 403 for a student outside their class.

---

### Task 1: Migrations, models, factory, and service provider registration

**Files:**
- Create: `database/migrations/<timestamp>_create_guardians_table.php`
- Create: `database/migrations/<timestamp>_create_guardian_student_table.php`
- Create: `app/Modules/Identity/Models/Guardian.php`
- Create: `app/Modules/Identity/Factories/GuardianFactory.php`
- Modify: `app/Modules/Identity/IdentityServiceProvider.php` — register `GuardianPolicy`
- Modify: `app/Modules/Core/Models/Student.php` — add `guardians()` BelongsToMany and `siblings()` helper
- Create: `app/Modules/Identity/Policies/GuardianPolicy.php`
- Test: `tests/Feature/Identity/GuardianMigrationTest.php`

**Interfaces:**
- Produces: `Guardian` model with fillable `full_name, relation, phone, whatsapp, email, preferred_channel, receive_reports, is_primary, address, occupation, notes, user_id`; pivot `guardian_student` with `guardian_id, student_id, relation, is_primary, receive_reports`; `Student::guardians()` BelongsToMany; `Student::siblings()` returning students sharing a guardian.

- [ ] **Step 1: Write failing migration test**

```php
// tests/Feature/Identity/GuardianMigrationTest.php
test('guardians table has expected columns', function () {
    expect(Schema::hasColumns('guardians', [
        'id', 'full_name', 'phone', 'whatsapp', 'email',
        'preferred_channel', 'receive_reports', 'is_primary',
        'address', 'occupation', 'notes', 'user_id',
        'created_at', 'updated_at',
    ]))->toBeTrue();
});

test('guardian_student pivot has expected columns', function () {
    expect(Schema::hasColumns('guardian_student', [
        'guardian_id', 'student_id', 'relation', 'is_primary', 'receive_reports',
    ]))->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=GuardianMigrationTest --compact`
Expected: FAIL — tables do not exist.

- [ ] **Step 3: Create the migrations**

`guardians` migration columns:
- `id` bigIncrements
- `full_name` string(150)
- `phone` string(30)->nullable()
- `whatsapp` string(30)->nullable()
- `email` string(150)->nullable()
- `preferred_channel` enum(['sms','whatsapp','email'])->default('sms')
- `receive_reports` boolean->default(true)
- `is_primary` boolean->default(false)
- `address` string(255)->nullable()
- `occupation` string(100)->nullable()
- `notes` text->nullable()
- `user_id` unsignedBigInteger->nullable()->constrained('users')->nullOnDelete()
- timestamps

`guardian_student` pivot:
- `id` bigIncrements (needed for Eloquent withPivot update)
- `guardian_id` unsignedBigInteger->constrained('guardians')->cascadeOnDelete()
- `student_id` unsignedBigInteger->constrained('students')->cascadeOnDelete()
- `relation` string(40)->default('Parent/Guardian')
- `is_primary` boolean->default(false)
- `receive_reports` boolean->default(true)
- unique(['guardian_id','student_id'])

- [ ] **Step 4: Create `Guardian` model** in `app/Modules/Identity/Models/Guardian.php`

Namespace: `App\Modules\Identity\Models\Guardian`; fillable as listed above; `casts()`: `receive_reports => 'boolean'`, `is_primary => 'boolean'`; relationship `students(): BelongsToMany` through `guardian_student` pivot with `withPivot(['relation','is_primary','receive_reports'])`; `newFactory()` returning `GuardianFactory`.

- [ ] **Step 5: Add `guardians()` and `siblings()` to `Student`**

`guardians()`: `BelongsToMany` through `guardian_student` with `withPivot(['relation','is_primary','receive_reports'])`.

`siblings()`: returns students that share at least one guardian with `$this`, excluding `$this`:
```php
public function siblings(): Builder
{
    $guardianIds = $this->guardians()->pluck('guardians.id');
    return Student::whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $guardianIds))
        ->where('id', '!=', $this->id);
}
```

- [ ] **Step 6: Create `GuardianFactory`** in `app/Modules/Identity/Factories/GuardianFactory.php`

Standard fake data: `full_name`, nullable `phone` (`+255` prefix + 9 digits), nullable `email`, `preferred_channel` random of three values, `receive_reports` true, `is_primary` false, `address/occupation/notes` nullable.

- [ ] **Step 7: Create `GuardianPolicy`** in `app/Modules/Identity/Policies/GuardianPolicy.php`

```php
public function viewAny(User $user): bool   { return $user->can('guardians.view'); }
public function view(User $user, Guardian $guardian): bool { return $user->can('guardians.view'); }
public function create(User $user): bool    { return $user->can('guardians.manage'); }
public function update(User $user, Guardian $guardian): bool { return $user->can('guardians.manage'); }
public function delete(User $user, Guardian $guardian): bool { return $user->can('guardians.manage'); }
```

- [ ] **Step 8: Register policy in `IdentityServiceProvider`**

Add `Gate::policy(Guardian::class, GuardianPolicy::class);` to `boot()`.

- [ ] **Step 9: Seed `guardians.view` and `guardians.manage` permissions in `RolesAndPermissionsSeeder`**

Add to the seeder's permission list; assign `guardians.view` to roles: `super_admin`, `admin`, `head_of_primary`, `head_of_secondary`, `deputy_lower_secondary`, `deputy_upper_secondary`, `homeroom_teacher`, `assistant_teacher`, `subject_teacher`, `receptionist`, `accountant`; assign `guardians.manage` to: `super_admin`, `admin`, `head_of_primary`, `head_of_secondary`, `receptionist`, `accountant`.

> Note: check the seeder's existing pattern for how roles are looked up (`Role::findByName`).

- [ ] **Step 10: Run test to verify it passes**

Run: `php artisan test --filter=GuardianMigrationTest --compact`
Expected: PASS

- [ ] **Step 11: Pint**

Run: `vendor/bin/pint --dirty --format agent`

- [ ] **Step 12: Commit**

```
git add database/migrations/ app/Modules/Identity/Models/Guardian.php \
  app/Modules/Identity/Factories/GuardianFactory.php \
  app/Modules/Identity/Policies/GuardianPolicy.php \
  app/Modules/Identity/IdentityServiceProvider.php \
  app/Modules/Core/Models/Student.php \
  database/seeders/RolesAndPermissionsSeeder.php \
  tests/Feature/Identity/GuardianMigrationTest.php
git commit -m "Add guardians table, pivot, model, policy, and permissions (task 1.5)"
```

---

### Task 2: Phone/email normalisation service and duplicate-detection

**Files:**
- Create: `app/Modules/Identity/Services/GuardianMatcher.php`
- Test: `tests/Unit/Identity/GuardianMatcherTest.php`

**Interfaces:**
- Consumes: `Guardian` model (Task 1)
- Produces: `GuardianMatcher::normalisePhone(string $raw): string` — Tanzania-normalised or as-is; `GuardianMatcher::normaliseEmail(string $raw): string` — lowercase trimmed; `GuardianMatcher::findMatches(string $phone = null, string $email = null): Collection<Guardian>` — guardians whose normalised phone or email matches.

- [ ] **Step 1: Write failing unit tests**

```php
// tests/Unit/Identity/GuardianMatcherTest.php
uses(RefreshDatabase::class);

test('normalises 0712 to +255712', function () {
    expect(GuardianMatcher::normalisePhone('0712345678'))->toBe('+255712345678');
});

test('leaves +255 international unchanged', function () {
    expect(GuardianMatcher::normalisePhone('+255712345678'))->toBe('+255712345678');
});

test('leaves non-Tanzania numbers unchanged', function () {
    expect(GuardianMatcher::normalisePhone('+447911123456'))->toBe('+447911123456');
});

test('lowercases and trims email', function () {
    expect(GuardianMatcher::normaliseEmail('  ALICE@EXAMPLE.COM  '))->toBe('alice@example.com');
});

test('findMatches returns guardian with matching normalised phone', function () {
    Guardian::factory()->create(['phone' => '+255712345678']);
    $matches = GuardianMatcher::findMatches(phone: '0712345678');
    expect($matches)->toHaveCount(1);
});

test('findMatches returns guardian with matching email', function () {
    Guardian::factory()->create(['email' => 'alice@example.com']);
    $matches = GuardianMatcher::findMatches(email: 'ALICE@EXAMPLE.COM');
    expect($matches)->toHaveCount(1);
});

test('findMatches returns empty when no match', function () {
    $matches = GuardianMatcher::findMatches(phone: '0799999999');
    expect($matches)->toBeEmpty();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=GuardianMatcherTest --compact`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement `GuardianMatcher`**

`normalisePhone(string $raw): string` — if starts with `0` and has 10 digits, replace leading `0` with `+255`; otherwise return unchanged.

`normaliseEmail(string $raw): string` — `strtolower(trim($raw))`.

`findMatches(?string $phone = null, ?string $email = null): \Illuminate\Support\Collection` — query guardians where `phone = normalisePhone($phone)` OR `email = normaliseEmail($email)` (only include each clause when the value is non-null/non-empty).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=GuardianMatcherTest --compact`
Expected: PASS

- [ ] **Step 5: Pint and commit**

```
vendor/bin/pint --dirty --format agent
git add app/Modules/Identity/Services/GuardianMatcher.php tests/Unit/Identity/GuardianMatcherTest.php
git commit -m "Add GuardianMatcher for phone/email normalisation and duplicate detection (task 1.5)"
```

---

### Task 3: Guardian controller, routes, Form Requests, and Actions

**Files:**
- Create: `app/Modules/Identity/Http/Controllers/GuardianController.php`
- Create: `app/Modules/Identity/Http/Controllers/GuardianStudentController.php` (link/unlink pivot)
- Create: `app/Modules/Identity/Http/Requests/StoreGuardianRequest.php`
- Create: `app/Modules/Identity/Http/Requests/UpdateGuardianRequest.php`
- Create: `app/Modules/Identity/Http/Requests/LinkGuardianRequest.php`
- Create: `app/Modules/Identity/Actions/StoreGuardianAction.php`
- Create: `app/Modules/Identity/Actions/UpdateGuardianAction.php`
- Create: `app/Modules/Identity/Actions/LinkGuardianAction.php`
- Modify: `app/Modules/Identity/routes.php` — add guardian routes
- Test: `tests/Feature/Identity/GuardianTest.php`

**Interfaces:**
- Consumes: `GuardianMatcher` (Task 2), `Guardian`, `Student`, `AuditService`, policies (Task 1)
- Produces: routes `guardians.store`, `guardians.update`, `students.guardians.search`, `students.guardians.link`, `students.guardians.unlink`

Routes to add (inside the existing `web,auth,verified` group):

```php
// Guardian CRUD
Route::post('guardians', [GuardianController::class, 'store'])->name('guardians.store');
Route::patch('guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');

// Per-student: search for existing guardians to link, link, unlink
Route::get('students/{student}/guardians/search', [GuardianStudentController::class, 'search'])->name('students.guardians.search');
Route::post('students/{student}/guardians', [GuardianStudentController::class, 'link'])->name('students.guardians.link');
Route::delete('students/{student}/guardians/{guardian}', [GuardianStudentController::class, 'unlink'])->name('students.guardians.unlink');
```

- [ ] **Step 1: Write failing route and action tests**

```php
// tests/Feature/Identity/GuardianTest.php
uses(RefreshDatabase::class);

beforeEach(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

// helper: manager user (admin/receptionist level)
function guardianManager(): User { ... givePermissionTo(['guardians.manage', 'guardians.view', 'students.view']) }
function guardianViewer(): User  { ... givePermissionTo(['guardians.view', 'students.view']) }

test('guardian routes are registered', function () {
    expect(Route::has('guardians.store'))->toBeTrue();
    expect(Route::has('guardians.update'))->toBeTrue();
    expect(Route::has('students.guardians.search'))->toBeTrue();
    expect(Route::has('students.guardians.link'))->toBeTrue();
    expect(Route::has('students.guardians.unlink'))->toBeTrue();
});

test('store creates a guardian and returns match suggestion when phone matches', function () {
    // existing guardian with same normalised phone
    $existing = Guardian::factory()->create(['phone' => '+255712345678']);
    $actor = guardianManager();
    $this->actingAs($actor);

    $response = $this->post('/guardians', [
        'full_name' => 'Jane Doe',
        'phone' => '0712345678',
        'email' => null,
        'preferred_channel' => 'sms',
    ]);

    // Returns 422 with match suggestion, not a new guardian
    $response->assertStatus(422);
    $response->assertJsonFragment(['match_id' => $existing->id]);
});

test('store creates a guardian when no match exists', function () {
    $actor = guardianManager();
    $this->actingAs($actor);

    $response = $this->post('/guardians', [
        'full_name' => 'Jane Doe',
        'phone' => '0799111222',
        'preferred_channel' => 'sms',
    ]);

    $response->assertRedirect();
    expect(Guardian::where('phone', '+255799111222')->exists())->toBeTrue();
});

test('link attaches a guardian to a student via pivot', function () {
    [$year, $class] = array_values(makeClassWithYear());
    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => $year->id, 'status' => 'active']);
    $guardian = Guardian::factory()->create();
    $actor = guardianManager();
    $this->actingAs($actor);

    $response = $this->post("/students/{$student->id}/guardians", [
        'guardian_id' => $guardian->id,
        'relation' => 'Mother',
        'is_primary' => true,
        'receive_reports' => true,
    ]);

    $response->assertRedirect();
    expect($student->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
});

test('unlink detaches guardian from student', function () { ... });

test('viewer cannot create guardian', function () {
    $actor = guardianViewer();
    $this->actingAs($actor)->post('/guardians', ['full_name' => 'X', 'preferred_channel' => 'sms'])
        ->assertForbidden();
});

test('guardian changes are audited', function () { ... });
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=GuardianTest --compact`
Expected: FAIL — routes not found.

- [ ] **Step 3: Create `StoreGuardianRequest`**

Validate: `full_name` required string max:150; `phone` nullable string max:30; `whatsapp` nullable string max:30; `email` nullable email max:150; `preferred_channel` required in:sms,whatsapp,email; `receive_reports` boolean; `is_primary` boolean; `address` nullable string max:255; `occupation` nullable string max:100; `notes` nullable string; `confirm_match_id` nullable integer (used to skip duplicate check).

- [ ] **Step 4: Create `StoreGuardianAction`**

Signature: `execute(array $data, User $actor): Guardian`

Logic:
1. `Gate::forUser($actor)->authorize('create', Guardian::class)`
2. If `confirm_match_id` absent: call `GuardianMatcher::findMatches($data['phone'] ?? null, $data['email'] ?? null)`. If matches exist, throw a custom `GuardianMatchException` carrying the first match's id/full_name — the controller turns this into a 422 JSON response.
3. Normalise phone (`GuardianMatcher::normalisePhone`) and email (`GuardianMatcher::normaliseEmail`) before saving.
4. `DB::transaction`: create `Guardian`; `AuditService::log($actor, 'create', 'guardian', $guardian->id, null, $guardian->toArray())`.
5. Return `$guardian`.

- [ ] **Step 5: Create `GuardianController`**

Thin: `store` calls `StoreGuardianAction`; catches `GuardianMatchException` → return back with errors `['match_id' => $e->getMatchId(), 'match_name' => $e->getMatchName()]` and HTTP 422; on success redirect to `students.show` if `redirect_to_student_id` passed, otherwise back.

`update` calls `UpdateGuardianAction`; redirect back with message.

- [ ] **Step 6: Create `LinkGuardianRequest`**

Validate: `guardian_id` required integer exists:guardians,id; `relation` required string max:40; `is_primary` boolean; `receive_reports` boolean.

- [ ] **Step 7: Create `LinkGuardianAction`**

Signature: `execute(Student $student, Guardian $guardian, array $pivotData, User $actor): void`

Logic: `Gate::forUser($actor)->authorize('manage', $student)` (re-use students.manage or guardians.manage — check which permission is more appropriate; use `guardians.manage`); `DB::transaction`: `$student->guardians()->syncWithoutDetaching([$guardian->id => $pivotData])` (attach if not already linked, else update pivot); `AuditService::log`.

- [ ] **Step 8: Create `GuardianStudentController`**

`search(Request $request, Student $student): JsonResponse` — authorize `guardians.view`; validate `q` min:2; call `GuardianMatcher::findMatches` or query by name `like`; return JSON collection (id, full_name, phone, email).

`link(LinkGuardianRequest $request, Student $student): RedirectResponse` — authorize `guardians.manage`; resolve `Guardian::findOrFail`; call `LinkGuardianAction`; redirect to `students.show`.

`unlink(Request $request, Student $student, Guardian $guardian): RedirectResponse` — authorize `guardians.manage`; `$student->guardians()->detach($guardian->id)`; audit; redirect.

- [ ] **Step 9: Add routes to `app/Modules/Identity/routes.php`**

Inside the existing `web,auth,verified` group.

- [ ] **Step 10: Run test to verify it passes**

Run: `php artisan test --filter=GuardianTest --compact`
Expected: PASS

- [ ] **Step 11: Pint and commit**

```
vendor/bin/pint --dirty --format agent
git add app/Modules/Identity/ tests/Feature/Identity/GuardianTest.php
git commit -m "Add guardian controller, actions, and routes with duplicate-detection (task 1.5)"
```

---

### Task 4: Student show page — Guardians tab and Siblings section

**Files:**
- Modify: `app/Modules/Core/Http/Controllers/StudentController.php` — load guardians + siblings in `show()`
- Modify: `resources/js/pages/students/show.tsx` — add Guardians tab and Siblings section
- Modify: `resources/js/types/index.d.ts` — add `Guardian` type, extend `Student`
- Test: `tests/Feature/Identity/GuardianTest.php` — add HTTP page-data assertions

**Interfaces:**
- Consumes: `Student::guardians()`, `Student::siblings()` (Task 1), guardian routes (Task 3)

- [ ] **Step 1: Add page-data test**

Add to `GuardianTest.php`:

```php
test('student show page carries guardians and siblings', function () {
    $student = Student::factory()->create();
    $guardian = Guardian::factory()->create();
    $sibling  = Student::factory()->create();
    // link guardian to both students
    $student->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
    $sibling->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    $actor = adminUser(); // has students.view + guardians.view via super_admin bypass
    $this->actingAs($actor);

    $response = $this->get("/students/{$student->id}");
    $response->assertInertia(fn ($page) =>
        $page->has('student.guardians')
             ->has('student.siblings')
    );
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter="student show page carries guardians" --compact`
Expected: FAIL — missing props.

- [ ] **Step 3: Update `StudentController::show()`**

Add to the `load()` chain: `'guardians'` and a `siblings` prop computed from `$student->siblings()->with('activeEnrollment.schoolClass.yearGroup.section')->get()`. Pass `canManageGuardians` prop: `$user->can('guardians.manage')`.

- [ ] **Step 4: Add `Guardian` type and extend `Student` type**

In `resources/js/types/index.d.ts`:
```ts
export interface Guardian {
    id: number;
    full_name: string;
    phone: string | null;
    whatsapp: string | null;
    email: string | null;
    preferred_channel: 'sms' | 'whatsapp' | 'email';
    receive_reports: boolean;
    is_primary: boolean;
    address: string | null;
    occupation: string | null;
    notes: string | null;
    pivot?: { relation: string; is_primary: boolean; receive_reports: boolean };
}
```
Add to `Student`: `guardians?: Guardian[]; siblings?: Student[];`

- [ ] **Step 5: Add Guardians tab and Siblings section to `show.tsx`**

Use shadcn `Tabs`/`TabsList`/`TabsTrigger`/`TabsContent` or a simple section below the existing profile details — follow whichever pattern is already in `show.tsx`. Do not add a new shadcn component if the existing page already renders sections with headers.

Guardians section shows a table (full_name, relation, primary badge, phone, email, receive_reports). With `canManageGuardians`: "Add guardian" button opens an inline form with a name/phone/email search field that calls `students.guardians.search` and shows suggestions; a "Link existing" path and a "Create new" path; an Unlink button on each row.

Siblings section shows a small list of student names with their class, each linking to `students.show`.

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter="student show page carries guardians" --compact`
Expected: PASS

- [ ] **Step 7: Run TS checks**

Run: `npm run types && npm run lint`

- [ ] **Step 8: Pint and commit**

```
vendor/bin/pint --dirty --format agent
git add app/Modules/Core/Http/Controllers/StudentController.php \
  resources/js/pages/students/show.tsx \
  resources/js/types/index.d.ts \
  tests/Feature/Identity/GuardianTest.php
git commit -m "Add guardians and siblings to student show page (task 1.5)"
```

---

### Task 5: Guardian edit page

**Files:**
- Create: `resources/js/pages/guardians/edit.tsx`
- Create: `app/Modules/Identity/Http/Controllers/GuardianController.php` `edit()` method (add to existing controller)
- Modify: `app/Modules/Identity/routes.php` — add `GET guardians/{guardian}/edit`
- Test: `tests/Feature/Identity/GuardianTest.php` — add update test

**Interfaces:**
- Consumes: `guardians.update` route (Task 3), `Guardian` type (Task 4)

- [ ] **Step 1: Add update test**

```php
test('update changes guardian fields and audits', function () {
    $guardian = Guardian::factory()->create(['full_name' => 'Old Name']);
    $actor = guardianManager();
    $this->actingAs($actor);

    $this->patch("/guardians/{$guardian->id}", [
        'full_name' => 'New Name',
        'preferred_channel' => 'whatsapp',
    ])->assertRedirect();

    expect($guardian->fresh()->full_name)->toBe('New Name');
    expect(AuditEvent::where('entity_type', 'guardian')->where('action', 'update')->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Expected: FAIL — route not registered or action not found.

- [ ] **Step 3: Create `UpdateGuardianAction`**

Signature: `execute(Guardian $guardian, array $data, User $actor): void`

Normalise phone and email; `DB::transaction`: `$guardian->update($data)`; `AuditService::log($actor, 'update', 'guardian', $guardian->id, $before, $guardian->fresh()->toArray())`.

- [ ] **Step 4: Add `edit()` and complete `update()` to `GuardianController`**

`edit()`: authorize `update`; return Inertia render `guardians/edit` with `guardian`.
`update(UpdateGuardianRequest $request, Guardian $guardian)`: call `UpdateGuardianAction`; redirect back.

- [ ] **Step 5: Add `GET guardians/{guardian}/edit` route**

- [ ] **Step 6: Create `resources/js/pages/guardians/edit.tsx`**

Simple form matching the `StoreGuardianRequest` fields; labels and inline errors; uses `useForm` from Inertia; `patch` on submit.

- [ ] **Step 7: Run test to verify it passes**

Run: `php artisan test --filter=GuardianTest --compact`
Expected: all PASS.

- [ ] **Step 8: TS checks, Pint, and commit**

```
npm run types && npm run lint
vendor/bin/pint --dirty --format agent
git add app/Modules/Identity/ resources/js/pages/guardians/ tests/Feature/Identity/GuardianTest.php
git commit -m "Add guardian edit page and update action (task 1.5)"
```

---

### Task 6: Full test pass, R-table, and tick the plan

**Files:**
- Modify: `docs/03-plan.md` — tick 1.5

- [ ] **Step 1: Run the full test suite**

Run: `php artisan test --compact`
Expected: all green.

- [ ] **Step 2: Run TS checks and Pint**

Run: `npm run types && npm run lint && vendor/bin/pint --dirty --format agent`

- [ ] **Step 3: Report R-table back to the user (not in a file)**

| Req | What proves it |
|-----|----------------|
| R9 guardians fields | migration test + `GuardianMigrationTest` |
| R9 pivot fields | migration test |
| R10 phone/email normalisation | `GuardianMatcherTest` (3 phone cases + 1 email) |
| R11 match suggestion, no auto-merge | `GuardianTest` store-with-match-returns-422 |
| R11 two parents | `GuardianTest` link two guardians with different `is_primary` values |
| R12 siblings | `GuardianTest` student show page carries siblings |
| R13 permissions | `GuardianTest` viewer-cannot-create + manager-can |
| R13 audit | `GuardianTest` update audited |
| R14 add/edit/link pages | `GuardianTest` HTTP page data + edit test |

- [ ] **Step 4: Tick task 1.5 in `docs/03-plan.md`**

Change `- [ ] 1.5 Guardians` → `- [x] 1.5 Guardians`.

- [ ] **Step 5: Commit**

```
git add docs/03-plan.md
git commit -m "Tick task 1.5 in plan"
```
