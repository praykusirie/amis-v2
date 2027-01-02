# Release checklist: go-live 4 January 2027

Moving the real database from the Term 1 import state to current master, in one calm evening. Written for the owner. Names of keys only: **never paste a password, key or token into a chat, a ticket or this file.**

Status of what is written here: read from the repo (migrations, seeders, config, `deploy/`, `docs/deploy-test.md`) and from the migration list the owner pasted. **Nothing was run against the real database or the real server.** Lines marked **to check** are facts only the owner can read on the host.

## 0. Read this first

**Five things need an owner decision or action before Sunday** (details in the sections named):

1. **How the files get to the server** (section e.2). The existing deploy script (`deploy/post-deploy.sh`) is for the test site only: it refuses to run unless `APP_ENV=staging` and it can seed or wipe the database. It must never be used on the real site. A production deploy path does not exist yet. This list uses a manual upload.
2. **The address: decided.** `https://myamis.arushameru.sc.tz`, same layout as the test site. The old `https://arushameru.sc.tz/gradebook/index.php` keeps working as a redirect (section e.3).
3. **Real mail** (section d): `PORTAL_INVITE_EMAIL` stays `false`, so parents are activated by code. But a staff member's "set password" and "forgot password" links are **emails** (the Staff screen has "Resend set password"), and an admin cannot type a password for someone. With `MAIL_MAILER=log` no staff member can set or reset a password. Decide a real mailer before go-live (it is the existing mailer; the app never sends from local or test).
4. **The files that are not in the database** (risk R3): pupil photos, logos, stamps and signatures live in `storage/app/private`. Copy that folder, or they are gone.
5. **Switching to Term 2** (section f, step 4): it **closes and locks Term 1 and cannot be undone** from the screen. Do it only when Term 1 results are released and the cards are done.

**Order of the evening** (one order, used everywhere below). The site is reachable early, behind the password box, so the smoke test can run over HTTPS before anyone else can see it:

1. Backup, then rehearsal on a scratch copy (a).
2. New empty database, folder, symlink, `.env`, password box **on** (e.2).
3. Files up, `storage/app/private` copied, dump imported (e.2).
4. Commands: migrate, role seeder, term switch, optimize, `readiness:go-live` (f).
5. Tick the role switches and sections it names, run readiness again (c).
6. Smoke test through the password box, then clean up (g).
7. Password box **off**, cron lines **on**, announce (e.2 step 10).
8. **Monday morning, before any teacher enters a mark:** switch both levels to Term 2 (section f, step 4), then put the old-address redirect live (section e.3).

Also before the dump, **planned and not yet built** (waits for the owner's OK on two plans): staff sign-in passwords (section j).

---

## a) Backup first, and the way back

**Before anything changes**

- Take a full dump of the real local database (structure and data, `utf8mb4`). Keep it somewhere that is not the machine that made it.
- Verify it opens: create an empty **scratch** database on your own machine (for example `amis_scratch`), import the dump there, and check three numbers against the source: count of `users`, `students` and `migrations` rows. **Keep it until the rehearsal below is done.**
- Copy the `storage/app/private` folder (photos and report assets) to the same safe place.
- Write down the `migrate:status` output (you already have it). Keep the `.env` of the local real setup, it holds the `APP_KEY` you will reuse (risk R2).

**Rehearsal (strongly recommended, 20 minutes).** The five pending migrations (section b) have not yet run on a copy of your real data. Run them on the scratch copy. **Danger:** the app in your own folder reads the real database from its `.env`. These commands make it use the scratch one for this window only. In PowerShell, in the app folder, **one line at a time**:

```
php artisan config:clear
$env:DB_DATABASE = 'amis_scratch'
php artisan db:show
```

**STOP here unless `db:show` prints `amis_scratch` as the database.** If it shows anything else, close the window and start again. Only then:

```
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan readiness:go-live
Remove-Item Env:DB_DATABASE
```

(The Term 2 switch is not part of the rehearsal.) Then drop `amis_scratch`. The database user must be allowed to use `amis_scratch`. If a migration fails here, it costs nothing and you know before Sunday.

**The way back**

- The import goes into a **new, empty** database, so the local database is never touched. If anything is wrong: switch the address off (section e.2, "switch off"), drop the new database, and nothing is lost.
- Do **not** try `migrate:rollback` on live. Three of the five pending migrations are data changes with an empty `down()`. The way back is the dump.
- After go-live, repeat the dump every evening for the first week (phpMyAdmin Export, or the host's backup tool).

---

## b) Migrations

**Baseline: the list the owner pasted** (the real local database): 66 migrations `Ran`, up to `2027_01_05_000002_grant_examination_permissions`. The repo now holds **71**. **Five are pending** and are the ones that matter on the real data. The host database is built from a dump of that database, so it has the same baseline.

Run order is the file name order. Two files share the date prefix `2027_01_06_000001`; they are independent of each other.

**The five pending migrations**

| # | Migration | What it does | Risk on a database with rows |
|---|---|---|---|
| 67 | `2027_01_06_000001_create_examination_excuse_requests` | New table; adds a nullable UNIQUE foreign key column to `examination_submissions` | None. NULLs do not clash. |
| 68 | `2027_01_06_000001_create_role_settings_table` | New table, then fills one row per existing role | **R1** below. |
| 69 | `2027_01_06_000002_give_admin_roles_manage` | Data only: gives `admin` the `roles.manage` permission, audited | None. Safe to run twice. |
| 70 | `2027_01_06_000003_give_managers_grant_below` | Data only: creates `staff.permissions.grant_below` if missing; gives it to admin, both heads, both deputies, audited | None. Safe to run twice. |
| 71 | `2027_01_06_000004_give_managers_assign_sections` | Data only: creates `staff.sections.assign_below` if missing; gives it to admin, both heads, both deputies (only where missing), one audit row per role. A role you customised keeps everything it has. | None. Safe to run twice. `down()` is empty. |

**R1, `role_settings` backfill.** It needs one unique label per role (`label_key` is the role name lower-cased with `_`, `-` and spaces treated as the same). If two roles' names differ only by case or those characters, the fill stops half-way and leaves the empty-ish table behind. With the 14 built-in roles it cannot happen. **Check before:** in phpMyAdmin run `SELECT name FROM roles ORDER BY name;` and compare with the 14 built-in names (section c). If the list has an extra or look-alike role, tell the developer before migrating. **If it fails anyway:** drop the table `role_settings`, delete nothing else, fix the role names, run `migrate --force` again (or restore the dump).

**All 71 migrations, in run order**

| # | Migration | Tables | Kind | Safe on a populated database? | On the real DB |
|---|---|---|---|---|---|
| 1 | `0001_01_01_000000_create_users_table` | users, password_reset_tokens, sessions | creates | New table(s). Safe. | Ran |
| 2 | `0001_01_01_000001_create_cache_table` | cache, cache_locks | creates | New table(s). Safe. | Ran |
| 3 | `0001_01_01_000002_create_jobs_table` | jobs, job_batches, failed_jobs | creates | New table(s). Safe. | Ran |
| 4 | `2026_12_01_213606_add_two_factor_columns_to_users_table` | users | alters | ADD COLUMN x3, all nullable. Safe. | Ran |
| 5 | `2026_12_02_232526_create_sections_table` | sections | creates | New table(s). Safe. | Ran |
| 6 | `2026_12_03_103032_create_permission_tables` | roles, permissions, model_has_*, role_has_permissions | creates | Creates the five Spatie tables (roles, permissions, and pivots). | Ran |
| 7 | `2026_12_03_103100_create_user_sections_table` | user_sections | creates | New table(s). Safe. | Ran |
| 8 | `2026_12_03_103101_create_user_permission_revokes_table` | user_permission_revokes | creates | New table(s). Safe. | Ran |
| 9 | `2026_12_03_103102_create_audit_events_table` | audit_events | creates | New table(s). Safe. | Ran |
| 10 | `2026_12_07_000001_create_academic_years_table` | academic_years | creates | New table(s). Safe. | Ran |
| 11 | `2026_12_07_000002_create_terms_table` | terms | creates | New table(s). Safe. | Ran |
| 12 | `2026_12_07_000003_create_level_terms_table` | level_terms | creates | New table(s). Safe. | Ran |
| 13 | `2026_12_07_000004_create_current_level_terms_table` | current_level_terms | creates | New table(s). Safe. | Ran |
| 14 | `2026_12_07_183110_create_year_groups_table` | year_groups | creates | New table(s). Safe. | Ran |
| 15 | `2026_12_07_183113_create_classes_table` | classes | creates | New table(s). Safe. | Ran |
| 16 | `2026_12_07_211318_add_is_active_to_users_table` | users | alters | ADD COLUMN with default true + index. Safe. | Ran |
| 17 | `2026_12_07_211320_create_staff_profiles_table` | staff_profiles | creates | New table(s). Safe. | Ran |
| 18 | `2026_12_08_000001_create_class_staff_table` | class_staff | creates | New table(s). Safe. | Ran |
| 19 | `2026_12_08_000002_create_students_table` | students | creates | New table(s). Safe. | Ran |
| 20 | `2026_12_08_000003_create_student_enrollments_table` | student_enrollments | creates | New table(s). Safe. | Ran |
| 21 | `2026_12_08_000004_create_student_leave_requests_table` | student_leave_requests | creates | New table(s). Safe. | Ran |
| 22 | `2026_12_08_134936_create_guardians_table` | guardians | creates | New table(s). Safe. | Ran |
| 23 | `2026_12_08_134937_create_guardian_student_table` | guardian_student | creates | New table(s). Safe. | Ran |
| 24 | `2026_12_09_083255_add_homeroom_constraints_to_class_staff_table` | class_staff | alters | Two UNIQUE keys on generated columns: FAILS if data already has 2 homerooms for a class or 1 teacher homeroom of 2 classes. Already ran. | Ran |
| 25 | `2026_12_09_083312_create_subjects_table` | subjects | creates | New table(s). Safe. | Ran |
| 26 | `2026_12_09_083313_create_teacher_assignments_table` | teacher_assignments | creates | New table(s). Safe. | Ran |
| 27 | `2026_12_09_083314_create_student_subjects_table` | student_subjects | creates | New table(s). Safe. | Ran |
| 28 | `2026_12_09_200000_create_imports_table` | imports | creates | New table(s). Safe. | Ran |
| 29 | `2026_12_09_200001_create_import_rows_table` | import_rows | creates | New table(s). Safe. | Ran |
| 30 | `2026_12_14_000001_add_request_context_to_audit_events_table` | audit_events | alters | ADD COLUMN x2 nullable on a growing table. Safe (short copy). | Ran |
| 31 | `2026_12_15_000001_add_updated_status_to_import_rows_table` | import_rows | alters | Widens an ENUM (table rebuild). Safe for a small table. | Ran |
| 32 | `2026_12_17_000001_create_grade_scales_tables` | grade_scales, grade_scale_bands | creates | New table(s). Safe. | Ran |
| 33 | `2026_12_17_000002_create_rating_scales_tables` | rating_scales, rating_scale_options | creates | New table(s). Safe. | Ran |
| 34 | `2026_12_17_000003_create_assessment_schemes_tables` | assessment_schemes, scheme_versions, scheme_components, scheme_report_subjects, level_term_schemes | creates | New table(s). Safe. | Ran |
| 35 | `2026_12_17_000004_create_numeric_scores_table` | numeric_scores | creates | New table(s). Safe. | Ran |
| 36 | `2026_12_17_000005_create_result_snapshots_table` | result_snapshots | creates | New table(s). Safe. | Ran |
| 37 | `2026_12_17_000006_add_current_assessment_to_level_terms` | level_terms | alters | ADD nullable ENUM. Safe. | Ran |
| 38 | `2026_12_17_000007_create_year_group_scheme_defaults` | year_group_scheme_defaults, level_term_schemes | creates + alters | New table + ADD COLUMN source with default on level_term_schemes. Safe. | Ran |
| 39 | `2026_12_18_000001_create_scheme_cpa_criteria_table` | scheme_cpa_criteria, scheme_subject_year_groups, cpa_ratings | creates | New table(s). Safe. | Ran |
| 40 | `2026_12_19_000001_create_legacy_id_map_table` | legacy_id_map | creates | New table (import bookkeeping). | Ran |
| 41 | `2026_12_19_000002_create_skill_ratings_tables` | scheme_skill_categories, scheme_skill_competencies, skill_ratings | creates | New table(s). Safe. | Ran |
| 42 | `2026_12_20_000001_create_report_exports_table` | report_exports | creates | New table(s). Safe. | Ran |
| 43 | `2026_12_21_000001_create_comment_rules_table` | comment_rules | creates | New table(s). Safe. | Ran |
| 44 | `2026_12_21_000002_create_report_comments_table` | report_comments | creates | New table(s). Safe. | Ran |
| 45 | `2026_12_21_000003_create_subject_comments_table` | subject_comments | creates | New table(s). Safe. | Ran |
| 46 | `2026_12_22_000001_create_daily_attendance_table` | daily_attendance | creates | New table(s). Safe. | Ran |
| 47 | `2026_12_22_000002_create_school_closures_table` | school_closures | creates | New table(s). Safe. | Ran |
| 48 | `2026_12_23_000001_create_daily_attendance_trash_table` | daily_attendance_trash | creates | New table(s). Safe. | Ran |
| 49 | `2026_12_23_000001_create_result_releases_table` | result_releases | creates | New table(s). Safe. | Ran |
| 50 | `2026_12_23_000002_create_report_attendance_table` | report_attendance | creates | New table(s). Safe. | Ran |
| 51 | `2026_12_24_000001_create_result_corrections_table` | result_corrections | creates | New table(s). Safe. | Ran |
| 52 | `2026_12_24_000002_create_settings_table` | settings | creates | New table(s). Safe. | Ran |
| 53 | `2026_12_24_000003_create_report_templates_table` | report_templates | creates | New table(s). Safe. | Ran |
| 54 | `2026_12_24_000004_create_report_assets_table` | report_assets | creates | New table(s). Safe. | Ran |
| 55 | `2026_12_24_000005_create_report_cards_table` | report_cards | creates | New table(s). Safe. | Ran |
| 56 | `2026_12_29_000001_create_report_card_terms_table` | report_card_terms | creates | New table(s). Safe. | Ran |
| 57 | `2026_12_29_000002_create_report_card_batches_table` | report_card_batches, report_card_batch_items | creates | New table(s). Safe. | Ran |
| 58 | `2026_12_30_000001_add_approval_to_report_cards` | report_cards | alters | Changes status ENUM, adds 8 nullable columns + FKs + index on report_cards (table rebuild). Safe, takes seconds on a few thousand rows. | Ran |
| 59 | `2026_12_30_000001_add_portal_login_to_users_table` | users | alters | users.email becomes NULLABLE (MODIFY, keeps the unique key); new unique login_phone (all NULL at first, so no clash). Safe. | Ran |
| 60 | `2026_12_30_000002_create_portal_invites_table` | portal_invites | creates | New table(s). Safe. | Ran |
| 61 | `2026_12_31_000001_create_saved_views_table` | saved_views | creates | New table(s). Safe. | Ran |
| 62 | `2026_12_31_000001_create_schemes_of_work_table` | schemes_of_work | creates | New table(s). Safe. | Ran |
| 63 | `2027_01_02_000001_create_homework_tables` | homework_posts, homework_attachments | creates | New table(s). Safe. | Ran |
| 64 | `2027_01_03_000001_create_lesson_plan_tables` | framework_codes, lesson_plans, lesson_plan_objectives, lesson_plan_framework_codes | creates | New table(s). Safe. | Ran |
| 65 | `2027_01_05_000001_create_examination_tables` | examination_windows, examination_submissions | creates | New table(s). Safe. | Ran |
| 66 | `2027_01_05_000002_grant_examination_permissions` | (data only) | data | DATA only: creates examinations.windows.manage, grants it to 6 roles; grants examinations.review to head_of_primary unless that role was edited by hand (audit check). Idempotent. Skips review if the key does not exist yet. | Ran |
| 67 | `2027_01_06_000001_create_examination_excuse_requests` | examination_excuse_requests, examination_submissions | creates + alters | New table + ADD nullable UNIQUE FK on examination_submissions (NULLs do not clash). Safe. | **PENDING** |
| 68 | `2027_01_06_000001_create_role_settings_table` | role_settings | creates | New table, then BACKFILLS one row per existing role. UNIQUE label_key: two roles whose names differ only by case, spaces, _ or - would abort the backfill half-way and leave the table behind. Check the role list first (section b risk R1). | **PENDING** |
| 69 | `2027_01_06_000002_give_admin_roles_manage` | (data only) | data | DATA only: gives admin roles.manage, audited. Idempotent. down() is empty. | **PENDING** |
| 70 | `2027_01_06_000003_give_managers_grant_below` | (data only) | data | DATA only: creates staff.permissions.grant_below if missing, gives it to admin, both heads, both deputies, audited. Idempotent. down() is empty. | **PENDING** |
| 71 | `2027_01_06_000004_give_managers_assign_sections` | (data only) | data | DATA only: creates staff.sections.assign_below if missing, gives it to admin, both heads, both deputies where missing, audited. Idempotent. down() is empty. | **PENDING** |

**Notes on older risky ones (already ran, listed so nothing is hidden):** the homeroom unique keys, the `users.email` nullable change, the `report_cards` approval columns and the enum widenings. None can run again on the imported dump, because `migrations` says they ran.

---

## c) Permissions, roles and menus

**What the seeder does on an existing database** (read from `RolesAndPermissionsSeeder`, not run on real data). It is additive and safe to run on the real database:

- It creates any permission key that does not exist yet, and gives a **new** key to the existing default roles listed for it.
- It creates any built-in role that does not exist, with its full default set.
- It fills `role_settings` for a role that has none.
- It **never removes** a permission and **never changes** a key that already exists on a role. So a key that already existed but was switched differently on the real Roles screen stays exactly as you left it.

So there are two layers: the seeder adds what is new, and **you tick by hand** what already existed and is different. `readiness:go-live` lists every remaining difference as `role X: switch Y ON` or `OFF`, so nothing has to be remembered.

**The switches** (Roles screen of the real database; ON unless stated)

| Role | Permission | State | Why |
|---|---|---|---|
| admission_officer | `parents.manage` | **ON** | Activates parent accounts |
| accountant | `parents.manage` | **OFF** | Owner's decision, 2026-12-30 |
| admin, head_of_primary, head_of_secondary, both deputies | `parents.manage` | ON | Parent portal access screen |
| admin | `roles.manage` | ON | Migration 69 does it: verify |
| admin, both heads, both deputies | `staff.permissions.grant_below` | ON | Migration 70 does it: verify |
| admin, both heads, both deputies | `staff.sections.assign_below` | ON | Migration 71 does it: verify. Lets them give or take away sections for staff below them, only sections they look after |
| admin, both heads, both deputies | `examinations.windows.manage` | ON | Exam windows (Phase 6a) |
| head_of_primary | `examinations.review` | ON | Primary reviews its own papers |
| print_coordinator | `examinations.print`, `examinations.edit_copies` | ON | Print queue |
| admin, both heads, both deputies | `reports.approve` | ON | Approve and publish report cards (deputies only inside their band) |
| admin, both heads | `reports.templates.manage` | ON | Report card branding: logos, stamp, signatures, motto |
| admin, both heads, both deputies | `attendance.daily.manage` | ON | **School closures** screen needs this |
| admin, both heads, both deputies | `planning.view`, `planning.approve` | ON | Planning overview and approvals |
| admin, both heads | `planning.manage` | ON | Deputies approve but do **not** write (owner) |
| homeroom_teacher, subject_teacher | `planning.view`, `planning.manage` | ON | Schemes of work **and homework** (homework reuses `planning.*`) |
| assistant_teacher | `planning.view`, `planning.manage` | **OFF** | Assistants never post or plan |

**Sections for print coordinators** (not a switch, a data step). A print coordinator sees only the sections they are given. In Staff, open Import, choose **Apply role changes to existing staff**: the list **replaces** each person's sections. Secondary coordinator: primary **and** secondary sections. Primary coordinator: primary only. `readiness:go-live` counts coordinators, heads and deputies that still have no section.

**Who gets which menu item** (an item shows only if the user holds its permission):

| Menu item | Permission | Default roles |
|---|---|---|
| Roles | `roles.manage` | super_admin, admin |
| Parent portal access | `parents.manage` | admin, heads, deputies, admission_officer |
| Schemes of work, Homework | `planning.view` | admin, heads, deputies, homeroom and subject teachers |
| Planning overview | `planning.approve` | admin, heads, deputies |
| Exam papers, Print worksheets | `examinations.submit` | admin, homeroom, assistant and subject teachers |
| Review papers | `examinations.review` | admin, head_of_primary, exam_reviewer |
| Print queue | `examinations.print` | admin, print_coordinator |
| Exam windows | `examinations.windows.manage` | admin, heads, deputies |
| Report card branding | `reports.templates.manage` | admin, heads |
| School closures | `attendance.daily.manage` | admin, heads, deputies, homeroom and assistant teachers |

Some items are also hidden by more than the permission (read from `AllowedNavigation`): Classes needs a leader role; School setup, Sections and Year groups are admin-only; Marks Entry, CPA, Skills, comments and absences need an assigned or homeroom class (leaders always see them); Exam papers and Print worksheets need at least one teaching assignment unless you are admin. So a teacher with the right switch and **no class assigned** sees a short menu. That is expected. School closures has no extra rule.

A **parent-only** account sees none of the staff menu: the parent portal has its own fixed menu.

**The 14 built-in roles:** super_admin, admin, head_of_secondary, head_of_primary, deputy_lower_secondary, deputy_upper_secondary, homeroom_teacher, assistant_teacher, subject_teacher, exam_reviewer, print_coordinator, admission_officer, accountant, parent.

---

## d) Configuration (names only)

Set these in the server `.env`. Values are yours; none is written here.

| Key | Live value | Note |
|---|---|---|
| `APP_NAME` | `AMIS` | |
| `APP_ENV` | `production` | **Not** `staging` |
| `APP_KEY` | the **same** key as the machine that made the dump | Risk R2. Never a new one. |
| `APP_DEBUG` | `false` | Must never be `true` |
| `APP_URL` | `https://myamis.arushameru.sc.tz` | Used in links. Must be `https`. |
| `APP_TIMEZONE` | as on the test site | Dates on screen use Africa/Dar_es_Salaam |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | as on the test site; level `warning` or higher | |
| `DB_CONNECTION` | `mariadb` | |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | the **new** database and user | A database user with rights on that one database only |
| `SESSION_DRIVER` | `database` | |
| `SESSION_LIFETIME` | `120` | Minutes (owner's decision) |
| `SESSION_SECURE_COOKIE` | `true` | |
| `CACHE_STORE` | `database` | |
| `QUEUE_CONNECTION` | `database` | **Required:** releasing results runs on the queue |
| `FILESYSTEM_DISK` | `local` | |
| `MAIL_MAILER` and the `MAIL_*` keys | decision (section 0, item 3) | With `log`, mail is **discarded**: no staff set-password or forgot-password link arrives |
| `PORTAL_INVITE_EMAIL` | `false` | Parents get an activation **code**; no invite email |
| `RODSMS_ENABLED` | `false` | No SMS in this release |
| `TRUSTED_PROXIES` | as the host requires | **to check** |

**Must NOT be set on live:** `DEMO_USER_PASSWORD` (anything demo), `LEGACY_DB_HOST`, `LEGACY_DB_PORT`, `LEGACY_DB_DATABASE`, `LEGACY_DB_USERNAME`, `LEGACY_DB_PASSWORD` (the old database must not be reachable from the live site), the `AWS_*` keys, `RESEND_API_KEY`, `ULTRAMSG_*`, `RODSMS_*` other than `RODSMS_ENABLED=false`, `REPORT_DISPATCH_ALLOW_REAL_MAILER`.

`REPORT_DISPATCH_ALLOW_REAL_MAILER`: the report-card email dispatch (4e) is **not in this release**, so the key does not exist here; leave it unset. When 4e comes back it stays OFF until you switch it on.

**Basic Auth gate** (the password box in front of the whole site, used on the test site): decide before opening. On live it should be **off**, because parents and teachers must reach the sign-in page. If you keep it on for the first evening while you test, remember to remove it before Monday.

---

## e) Server

### e.1 Limits, extensions and cron

| Item | Requirement | State |
|---|---|---|
| PHP | 8.3 (test site uses `ea-php83`) | **to check** |
| `post_max_size` | at least **25M** | **to check** |
| `upload_max_filesize` | at least **10M** (exam and worksheet uploads allow 10 MB; homework 5 MB per file, 15 MB per post) | **to check** |
| `memory_limit` | at least **256M** | **to check** |
| `max_execution_time` | at least **60** | **to check** |
| Extensions | gd, zip, intl, mbstring, pdo_mysql, fileinfo, xml, curl, bcmath, Zend OPcache, openssl, tokenizer, ctype, dom | **to check** (`docs/deploy-test.md` 2.10) |
| MariaDB | CI tests on 10.11; the host version is unknown (older may refuse the dump or the generated columns) | **to check** |

Check with the host's PHP: `php -r 'echo PHP_VERSION,"\n",ini_get("post_max_size"),"\n",ini_get("upload_max_filesize"),"\n",ini_get("memory_limit"),"\n";'` (or MultiPHP INI Editor). Below 25M/10M an upload fails; the app shows the real limit on the upload form and a clear message when a request is too big.

**Cron (two lines, every minute).** Replace `CPUSER` and the folder name. Both are needed: the queue runs result releases and exports; the scheduler runs the daily clean-ups.

```
cd /home/CPUSER/APPFOLDER && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >/dev/null 2>&1
cd /home/CPUSER/APPFOLDER && /usr/bin/flock -n storage/queue.lock /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=50 >/dev/null 2>&1
```

Do **not** add the third cron line from the test-site guide (the one running `deploy/post-deploy.sh`).

**Folders:** `storage` and `bootstrap/cache` writable by the PHP user; `storage/app/private` exists and is writable (`readiness:go-live` checks it). `php artisan storage:link` is **not** needed: nothing is served from `storage/app/public`. After deploy: `php artisan optimize`.

### e.2 Moving the real database and first deploy

Based on `docs/deploy-test.md` (the test site) and what you told me about Habari.

1. **Address: decided.** `myamis.arushameru.sc.tz`, a new subdomain, same layout as the test site. The steps below use it; use the same address in `APP_URL` and in the smoke test.
2. **Layout.** The app folder sits **outside** `public_html` (for example `~/amis`). A symlink from `public_html/<name>` points to `~/amis/public`. The subdomain's document root is that symlink. Check, as on the test site, that `https://<address>/.env` and `/storage/` answer "not found".
3. **New empty database and user.** In cPanel create a **new** MariaDB database (`utf8mb4`) and a user with rights on it alone. Never reuse the test site's database.
4. **Files up.** Upload the built release (PHP code, `vendor`, `public/build`) to the app folder. This is the same set the test site gets (`deploy/assemble.sh`); how it is built and sent for live is the decision in section 0, item 1. **Do not use `deploy/post-deploy.sh`, `.deploy-pending`, `.seed-pending` or `.wipe-pending` on live.** Then copy the `storage/app/private` folder you backed up.
5. **The `.env`.** Create it on the server by hand (section d). Permission 600. It is never committed and never sent in chat.
6. **Import the dump** into the new database.
   - **phpMyAdmin:** Import tab, the dump file. Limits: the upload size and the script time (often 2 to 5 minutes). A dump over the limit: split it, or gzip it (phpMyAdmin accepts `.sql.gz`), or use the host's Terminal: `mysql -u USER -p DATABASE < dump.sql` (it asks for the password; do not type it into the command).
   - **Character set:** the dump must be `utf8mb4`. **Collation error:** if the import stops with "Unknown collation", the local MariaDB is newer than the host. Export again choosing a compatible collation, or ask the developer.
   - **Foreign keys:** a normal dump switches the checks off for the import. If the import stops at a foreign-key error, it is in the wrong order: re-export with "disable foreign key checks" on.
   - **Check:** the same three counts as the scratch copy (`users`, `students`, `migrations`).
7. **Password box on from the first minute.** Put the same site password box as the test site (cPanel Directory Privacy, `docs/deploy-test.md` 1.11) on the address **before** the import, so nobody can reach a half-built site.
8. **Commands, role switches, readiness** (sections f and c), then the **smoke test** (section g), all through the password box.
9. **No demo data, no `.demo-pending` marker file** may exist in the app folder (`readiness:go-live` checks both).
10. **Open:** remove the password box, **then** add the two cron lines (section e.1). Announce.

**If the host has no terminal** (the test-site guide only mentions cron and File Manager, and SSH only "later"). Run the commands from a **one-off cron job**: in cPanel Cron Jobs, choose a single future minute (fill the minute, hour, day and month fields, so it fires once), with this line (replace `CPUSER` and `APPFOLDER`), then **delete the cron job straight after it ran**:

```
cd /home/CPUSER/APPFOLDER && ( /opt/cpanel/ea-php83/root/usr/bin/php artisan migrate --force; /opt/cpanel/ea-php83/root/usr/bin/php artisan db:seed --class=RolesAndPermissionsSeeder --force; /opt/cpanel/ea-php83/root/usr/bin/php artisan optimize; /opt/cpanel/ea-php83/root/usr/bin/php artisan readiness:go-live ) > storage/logs/golive.txt 2>&1
```

Open `storage/logs/golive.txt` in File Manager. The readiness lines in it are safe to paste into a chat. (The Term 2 switch is a screen, section f step 4.) Delete `golive.txt` afterwards.

**Simplest fallback, no host commands at all:** do steps 2 to 4 of section f on a **local scratch copy** (the rehearsal in section a, including the role seeder), check the readiness output there, then dump **that** scratch copy and import it into the host database. The host then needs no artisan command except `optimize`, which can be a one-off cron too.

**Switch off** (the emergency brake): remove the symlink in `public_html` (or rename it). The site is then unreachable and nothing else changes. Or put the password box back.


### e.3 The old address: `https://arushameru.sc.tz/gradebook/index.php` keeps working

**What must be true:** people who open an old v1 link land on the new system. On cutover the v1 folder is moved **out** of `public_html` as a backup, and a tiny redirect stands in `/gradebook`. **The v1 database is never touched.** The redirect carries no secrets and no query string.

**Do this Monday morning, after the Term 2 switch (not before: until then v1 is the live system).**

1. cPanel, **File Manager**, open `public_html`. Note the exact name of the v1 folder (`gradebook`).
2. **Rename** it to `gradebook-v1-backup`, then **Move** it to your home folder (`/home/CPUSER/`), **outside** `public_html`. Nobody can reach it by address any more. (The old database stays as it is.)
3. In `public_html`, create a new folder `gradebook`.
4. In it create `index.php` with **exactly** this (no secrets, no query string is forwarded):

```php
<?php
// Old AMIS v1 address: send everyone to the new system. Change 302 to 301 after one week.
header('Cache-Control: no-store');
header('Location: https://myamis.arushameru.sc.tz/', true, 302);
exit;
```

5. In the same folder create `.htaccess` with exactly this (it sends every other old URL to the same file):

```
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.php [L]
```

6. **Test**, in a private window: `https://arushameru.sc.tz/gradebook/index.php` must show the new sign-in page. Then also open `https://arushameru.sc.tz/gradebook/parent/login.php` and `https://arushameru.sc.tz/gradebook/`. **To check on the host:** the test-site guide says this host's front server serves files without reading `.htaccess`. If the deep link shows "not found" while `index.php` works, the `.htaccess` is not being used: create the same `index.php` inside the few old entry folders that matter (for example `gradebook/parent/` and any page teachers bookmarked). Do not guess: open a few real old links and fix the ones that fail.
7. **After one week**, change `302` to `301` in `index.php` (so browsers remember it). Not before: a 301 is cached hard and is awkward to undo.

**Rollback (back to v1 in two minutes):** in File Manager delete the new `public_html/gradebook` folder, move `gradebook-v1-backup` back into `public_html` and rename it `gradebook`. Because the v1 database was never touched, v1 runs as before. Anything entered in v2 meanwhile stays in v2.

**To check before Monday:** whether the v1 folder runs any **cron job** or is reached by another program (for example a phone app, a parent page on the school website, a bookmark on the notice board). If it is, tell me: the redirect would break it.

---

## f) One-time commands, in order

Run from the app folder on the server with the host's PHP (cPanel Terminal, SSH, or a one-off cron). Each is safe to run once.

| Step | Command | Expect |
|---|---|---|
| 1 | `php artisan migrate:status` | 66 `Ran`, 5 `Pending` |
| 2 | `php artisan migrate --force` | 5 migrations, each `DONE` |
| 3 | `php artisan db:seed --class=RolesAndPermissionsSeeder --force` | Prints the seeder name and `DONE`. Additive (section c). **Only this class.** |
| 4 | **Switch to Term 2** (a screen, not a command, see below) | Term 2 current for primary and secondary |
| 5 | `php artisan optimize:clear` then `php artisan optimize` | config, route and view caches built |
| 6 | `php artisan readiness:go-live` | See below |

**Step 4, the Term 2 switch** (read from `SwitchCurrentTermAction`). It needs Term 2 to exist in the current academic year with the start date **Monday 4 January 2027**, and a level term for primary and for secondary (**to check** on the real data: the Academic years screen). Switching a level **closes and locks its current term** (Term 1 marks can then only be corrected through a timed edit window), opens Term 2 and makes it current. **It cannot be undone from the screen** (it refuses to go back to an earlier term). So do it only when Term 1 results are released and cards are done. It also creates the Term 2 assessment scheme links automatically from the year-group defaults; that part fails **quietly**, so the readiness command checks for the links. If it reports none, run `php artisan assessment:create-term-links` (safe to repeat) or link them on the Term Schemes screen. Until you switch, readiness will show the current term as over: that is the point of the check.

**NEVER run on the real database:** `php artisan db:seed` without `--class`, `php artisan demo:seed`, `php artisan migrate:fresh`, `php artisan db:wipe`, `migrate:rollback`, `StagingAdminSeeder`. The demo seeder and `migrate:fresh` destroy or pollute real data.

**The readiness output.** Lines start with `OK`, `WARN` or `FAIL`; it prints counts, key names and yes/no only (no person's name, email, phone or pupil data), so it is safe to paste into a chat. The last line says whether anything blocks go-live.

| Line | Expected on go-live | If not |
|---|---|---|
| all 71 migrations applied | OK | `FAIL`: run step 2 |
| primary and secondary current term | OK, Term 2 from 2027-01-04 (a start up to a week ahead is OK; later is `WARN`) | `FAIL` if the term is over, closed or missing: do step 4 |
| assessment scheme links on the current term | OK, a count per level | `FAIL`: `php artisan assessment:create-term-links` |
| one current academic year | OK | `FAIL` |
| classes with no teacher assignment | 0 ideally | `WARN`: those classes have no teacher yet |
| homeroom teachers with no subject | 0 | `WARN`: they can only view marks |
| active accounts with no role | 0 | `WARN` |
| heads, deputies, print coordinators with no section | 0 | `WARN`: give sections (section c) |
| demo accounts, demo marker, demo password | 0, no, no | `WARN`: remove before opening |
| role_settings rows, outside the built-in 14 | 0, 0 | `FAIL` / `WARN` (R1) |
| permission keys exist | OK | `FAIL`: run step 3 |
| `role X: switch Y ON/OFF` | none | `WARN`: tick it (section c) |
| 5 report card layouts | OK | `FAIL` |
| school name and motto set | yes, yes | `WARN`: fill the school profile |
| queue, cache, session tables | OK | `FAIL` |
| failed jobs | 0 | `WARN` |
| private storage writable | yes | `FAIL` |
| mail driver is a real mailer | yes (if you chose real mail) | `WARN` on production with `log`: mail is discarded |
| `PORTAL_INVITE_EMAIL` | false | `WARN` if true |
| guardians with a portal login | a count (information) | |
| open exam windows | 0 | `WARN`: review and print are new, close them until tried |

What the command **cannot** see: whether the marks and attendance data are right, whether the right people hold the right role (only that the role switches match), whether files in `storage/app/private` are complete, or anything about the web server.

---

## g) Day-one smoke test (after the migration, before opening)

Everything that **writes** uses **one fake pupil and one fake family**: made-up names, a made-up phone number, never a real person. You create them in step 3 and clean up in step 13. The other steps only read.

| # | Do | Expect |
|---|---|---|
| 1 | Sign in as the super admin | Password, then the 2FA code, then the dashboard. (If 2FA fails for everyone: R2.) |
| 2 | Open Classes, then one class page | The class list and a class with its pupils |
| 3 | Students, New: add the fake pupil to one class (a class with a teacher you can sign in as). Add the fake family as that pupil's guardian. | The pupil is in the class list |
| 4 | Sign in as that class's **teacher** (or assign yourself on the fake pupil's class). Open Marks Entry, CPA Ratings, Attendance | Each opens only that teacher's classes; another teacher's class shows "not found" or nothing |
| 5 | As that teacher: enter **one** mark for the fake pupil and save, then **one** attendance mark for them | "Saved"; the value is there after a reload |
| 6 | Report cards: preview one card (the fake pupil's, or any, current term) | A PDF preview with the school name, motto and the right layout. It is **not** published. |
| 7 | Planning overview (as a head or admin) | The class and subject list with counts; a teacher gets "403" |
| 8 | As the teacher: Homework, post one with a small fake PDF to the fake pupil's class | It appears in the list with "visible to N pupils" |
| 9 | Parent portal access: find the fake family, issue an activation code | The code is shown once |
| 10 | In a private window (through the password box), open the activation link and sign up as the parent | Lands on the portal Overview with only the fake pupil |
| 11 | As the parent: open Homework, download the fake PDF; then try another pupil's number in the address bar | The file downloads; the other number says "not found" |
| 12 | As the parent, try `/dashboard` and `/students` | Redirected to the portal, and "403" |
| 13 | **Clean up:** as the teacher clear the fake mark and the fake attendance; withdraw the homework post; unlink the fake pupil from the fake family (Guardians screen); in Students mark the fake pupil **left**. Sign out everywhere. | The parent account can no longer see any child (the portal shows no pupil); the post is gone from the parent's view. The fake parent account itself stays; it has no data behind it. |
| 14 | (Only if the owner tried step 4 of section i first) Publish one Term 1 card of the fake pupil after the Term 2 switch | The publish action works on a closed Term 1; the parent portal then lists that card |

Stop and use the way back (section a) if step 1 or 4 fails. Note: the fake pupil stays in the database as a "left" pupil (and the audit keeps the actions). That is the price of a real test; it is not shown to parents or in class lists.

---

## h) What is NOT in this release

- **Report card email dispatch (4e):** paused. Results go to parents in April; the portal comes first. 4e returns later as a short "report ready" email plus a fallback.
- **Exams (Phase 6):** papers, review, print queue and windows exist, but the parent portal's exam timetable says "No exams scheduled yet". Students and parents never see exam papers.
- **Fees (Phase 10):** the portal says "Fees coming soon". No invoices.
- **Admissions (Phase 9):** none.
- **Messaging, SMS, push (Phase 11):** none. Parents are not notified of anything; they look in the portal.
- **Notices:** a school notices feature is not built; the portal shows an honest empty page.
- **Not imported:** v1 lesson plans and schemes of work (Phase 13). Teachers may upload an Excel or CSV scheme themselves.
- **Lesson plans:** optional and empty; the Mathematics framework-code list stays empty until the owner sends the eight names.
- **No virus scanning** on uploads (the host has none). Files are checked by type, size and content, stored outside the web folder, and never opened by the server.

---

## i) Held Term 1 cards (unpaid fees)

**The situation** (counts from the owner, live v1 secondary): 61 Term 1 report cards are held for unpaid fees and 24 are released; Term 2 has 134 released. In v1 the accountant released a card when the parent brought the bank slip. On Monday v1 is redirected away and the v2 finance module is on hold. **v2 has no fee hold at all** (`ReleaseHold` is an empty hook for Phase 10: it holds nobody). In v2 a card is "held" only by being **not published**. Parents see a card only when it is `published` or `sent`.

**Before opening (Sunday evening):**

1. Decide the list of cards that must stay held (secondary about 61; **primary: unknown, ask the owner**).
2. In v2, for each class of Term 1, open Report cards, choose Term 1, and check that exactly those cards are **not published**. Every card that is `published` is visible to that pupil's parents from the first minute. Use **Unpublish** for any card that should be held but shows as published.
3. `readiness:go-live` prints, per level, how many Term 1 cards parents can open and how many are not published. Compare those two numbers with the list. Pupils with **no** card at all are not counted in that line.
4. **Question for the owner:** were the v1 Term 1 cards imported as v2 report cards, or only as results? The publish route below needs an **approved** v2 card. If Term 1 has no v2 cards, a held pupil has nothing to publish and the parent sees only the Term 1 results archive (ask what the owner wants the parent to see until the bank slip is shown).

**The January routine:** when a parent shows a bank slip, an authorised person opens Report cards, chooses **Term 1** and the class, and publishes **that one pupil's** card (the publish action takes a list of pupils, so one card at a time works).

**After the Term 2 switch, can a single held card still be published?** Yes, read from the code. Publishing checks two things: the person (`reports.approve` **and** a leader with the whole class in scope) and that the report-card gate for that term and section is `open` (`report_card_terms`, mode `open`). The Term 2 switch closes and locks the **level term** (marks are locked) but **does not touch** `report_card_terms`, and the screen takes the term you choose, not only the current one. So Term 1 cards stay publishable **as long as the Term 1 gate for that section stays open** and the card is approved and not marked stale. Do not close the Term 1 gate. A stale card (marks changed after approval) needs to be regenerated and approved again first. **Not run on real data; confirm once in the smoke test** (step 14).

**Who can publish today, plainly:**

| Who | Can publish a card? |
|---|---|
| super_admin, admin | Yes |
| head_of_primary, head_of_secondary | Yes, in their own section |
| deputy_lower_secondary, deputy_upper_secondary | Yes, only inside their band |
| **accountant** | **No.** Holds no `reports.approve` and is not a leader. |
| **receptionist** | **No.** No such built-in role exists (the 14 roles are in section c); whoever sits at reception has no report-card rights. |
| teachers (homeroom, subject, assistant) | No |

**Proposal until the finance module exists:** the accountant sees the bank slip and tells the head of the section (or the deputy for that band) in writing (a note or a message through the school's own channel); the head or deputy publishes that one card. **Do not** give `reports.approve` to the accountant: it also approves and unpublishes whole classes, and it is not limited to Term 1. Permission tick list for this routine: none new. Heads and deputies already hold `reports.approve` (section c, switch table). If the owner wants the accountant to publish in person, that is a **new, narrower permission** (publish one pupil's card only) and a small change in code: a decision for the owner, not a tick.

**Risks:** a card published by mistake cannot be hidden from parents who already opened it (Unpublish hides it from the next visit only). Each publish is audited.

---

## j) Staff sign-in passwords before the dump (PLANNED, not built)

Primary staff get accounts with a temporary password and must change it at first login; secondary staff may carry over their v1 password. Both are **local commands run by the owner on the real local database before the dump**, each a separate plan waiting for the owner's OK. **Nothing in this section can be done yet.** When built, it will say:

1. Migrate the local database. 2. Run the command as a dry run and read the counts. 3. Apply. 4. Hand out the passwords (see below). 5. Take the dump. 6. `readiness:go-live` shows: staff accounts active, with a usable password, with a pending forced change, and with no way in (no password and no email).

**Handling the password file (Mode A):** it is written **outside the repo and outside any synced folder** (OneDrive, Google Drive, Dropbox), at a path you choose. One person hands the passwords out, in person or on paper, one per person. **Delete the file afterwards and empty the recycle bin.** Never put it in a chat, an email, a ticket or the repo. The command never prints a password and never writes one to the audit log or any other log.

**Login throttling that already exists:** 5 wrong tries per minute for one email from one address, 20 wrong tries per hour for one email, 50 login requests per minute from one address; the 2FA code has its own limit. `php artisan app:unlock-login <email>` clears a lock.

---
## Known risks

| # | Risk | What could go wrong | Mitigation |
|---|---|---|---|
| R1 | `role_settings` backfill aborts on look-alike role names | Migration 68 fails half-way, table left behind | Check the role list first (section b); rehearse on the scratch copy; the way back is drop the table, fix, rerun, or the dump |
| R2 | A different `APP_KEY` on the server | Every stored 2FA secret is encrypted with the key: nobody with 2FA can sign in | Reuse the key of the machine that made the dump. If it happens: `php artisan app:reset-super-admin-2fa` for the super admin, and staff re-enrol |
| R3 | Files are not in the database | Photos, logos, stamps and signatures missing, report cards without the crest | Copy `storage/app/private` with the dump; check one photo and one card preview in the smoke test |
| R4 | The test-site deploy script used on live | It requires `staging`, can seed or wipe | Do not use it. Manual upload (section e.2). A production deploy path is a separate, later change |
| R5 | Import limits or collation on the host | The dump stops half-way | Import into the **new** database only; check the counts; section e.2 step 6 |
| R6 | Queue cron missing | Results releases and exports wait forever | Both cron lines (section e.1); `readiness:go-live` shows failed jobs |
| R7 | Mail discarded (`MAIL_MAILER=log`) | Staff set-password and forgot-password links never arrive; an admin cannot type a password for anyone | Decide a real mailer (section 0, item 3) before go-live |
| R13 | Term 2 switch cannot be undone from the screen | Term 1 is closed and locked; a wrong switch needs the developer | Do it only after Term 1 results are released (section f, step 4); the dump from section a is the way back |
| R8 | Role switches not ticked | A head sees no Planning overview; a coordinator no print queue | The readiness output names each switch |
| R9 | A parent-activation code guessed | Too many wrong guesses lock a code (known trade-off) | The code is single-use, expires, and is audited; an admin can issue a new one |
| R10 | Open exam window on live | Review and print were only just built | `readiness:go-live` warns; keep windows closed until tried |
| R11 | Uploads over the host limits | Teachers see a failed upload | Limits in section e.1; the form shows the real limit |
| R12 | Basic Auth left on | Parents cannot reach the site on Monday | Decide on Sunday evening; the smoke test runs from a private window |
| R14 | The old-address redirect does not work for deep links | People with old bookmarks see "not found" | Test three old links (section e.3, step 6); put the same `index.php` in the old entry folders; rollback is two minutes |
| R15 | A held Term 1 card is visible to parents | A family that has not paid sees the card | Section i: check counts before opening; unpublish; v2 has no automatic fee hold |
| R16 | Staff cannot sign in on Monday | Primary staff have no password; secondary hashes not carried over | Section j, and a real mailer for Forgot password (section 0, item 3); the plans wait for the owner's OK |
