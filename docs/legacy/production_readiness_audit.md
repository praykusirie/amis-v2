# AMIS Systems: Production Readiness Audit

First-pass audit of both systems from reading the code. Items marked *verify* were found by search and need a line-by-line check before they are treated as confirmed.

## A. Secondary system (PHP + MySQL, live on cPanel)

### Critical / high
1. **Default super-admin auto-creation (`index.php`, around line 179).** A failed login for the default admin email makes the code try to create a `super_admin` with a hard-coded password that is written in the source. The "does it exist" check calls `prepare()` then `fetchColumn()` without `execute()`, so it always looks like the user is missing. If that account does not exist on the live site, anyone who reads this source can take it over; if it exists, the INSERT fails on the unique email. Remove the block and seed the first admin with a one-time command. Also check right now that the live site has no account with that default email and password.
2. **Raw SQL built by string interpolation (about 55 `query()`/`exec()` calls containing `$` variables).** The ones sampled (`results_export.php`, `grade_entry.php`) cast IDs with `intval()` or use a table name from code, so they look safe today, but they are one careless edit from SQL injection. *Verify* all 55. Target: Eloquent and query builder only.
3. **About 130 `@` error-suppression calls.** Failures are hidden, which is how the XAMPP session-path bug showed up as a silently empty session. Target: exceptions plus structured logging.
4. **Schema changes at runtime.** About 21 places run `CREATE TABLE IF NOT EXISTS` or `ALTER TABLE` from application code ("self-healing"). The app's DB user therefore needs DDL rights, and a page request can change the schema. Target: versioned Laravel migrations run at deploy time.
5. **No automated test pipeline.** Tests are about 33 standalone scripts plus one PHPUnit test, no CI, and several scripts point at a real database. Target: Pest/PHPUnit with a test database, run on every push in GitHub Actions.

### Medium
6. **Hand-rolled framework.** About 556 `require_once` calls in the API layer, global functions, no autoloading or dependency injection, giant files (`sms_center.php` 1,352 lines, `trash.php` 1,351 lines). Hard to test, change or onboard onto.
7. **CSRF is per-feature.** Tokens exist in several places (`feature_helpers.php`, `result_save_http.php`) but are checked ad hoc across 94 API endpoints. *Verify* that every state-changing endpoint is covered. Target: one middleware for all write routes.
8. **File-based sessions and rate limiting.** `session_bootstrap.php` picks a writable folder on disk and the login limiter is file-based. This breaks with several servers and was fragile on XAMPP. Target: database sessions and the framework limiter (the database is enough on cPanel).
9. **Uploads.** 10 `move_uploaded_file` calls against 11 MIME checks. *Verify* each upload validates type, size and extension, stores files outside the web root and serves them through authorized routes.
10. **Hardcoded paths and hosts.** About 23 references to localhost, XAMPP paths or `/Amis-Grade-Book`. Use environment configuration only.
11. **No dependency auditing.** `vendor/` is not in the repo and there is no `composer audit` or update routine. PHPMailer, Dompdf and PhpSpreadsheet need regular updates.
12. **Heavy inline HTML/JS in views,** per-page JavaScript, no component system or bundler, no accessibility pass.
13. **Manual deployment.** Files are uploaded through cPanel and migration scripts run by hand (`DEPLOY_NOTES.md`). No staging, no rollback, backups are a manual step.
14. **Cached PDFs on disk** (`report_cache.php`) with a hash stamp. Fine as an idea, but needs a clear invalidation rule and a cleanup job.

### Already good (keep these ideas)
Prepared statements in most queries (about 717), `password_hash` for passwords, httponly and SameSite cookies, CSP and HSTS headers, a permission catalogue with per-user overrides, a hierarchy-isolation rule, a recycle bin with restore, additive and idempotent migrations with a pre-migration backup, and a DB-guard script that confirms which database you are attached to.

## B. Primary system (Google Apps Script + Sheets)

1. **A spreadsheet is the database.** No constraints, no transactions, no foreign keys, and almost every function reads whole tabs with `getDataRange()` (about 40 places). It slows down as data grows and hits the 6-minute limit. Drifted data is possible, for example the Classes tab homeroom teacher differing from the Staff tab.
2. **Hardcoded IDs and admin email** in `00_Setup.js` (Drive folder ID, admin email). Move to Script Properties or configuration.
3. **Locking is rare.** Only the admission-number generator uses `LockService` properly, so concurrent saves of marks or students can overwrite each other.
4. **Dates as text.** Student DOBs are day-first text such as "16/12/2017"; `new Date(text)` in `reportcards.js` can silently misread them (a bug already fixed once).
5. **Broad OAuth scopes.** Full Drive, Spreadsheets, Docs and Gmail send. Any bug in the script can read or send everything.
6. **Access is Google domain login only.** Fine for staff, but there is no parent access, no 2FA control, no per-field audit beyond the Audit_Log tab, and no way to revoke a session.
7. **Email limits.** Gmail and MailApp daily quotas cap how many report cards can be sent per day.
8. **UI via `innerHTML`** in about 90 places (XSS risk if any value is not escaped), large inline scripts, no component reuse.
9. **Deploy by `clasp push`** from a laptop with no review, tests or staging copy.
10. **Single point of failure:** one Google account and one sheet, with no automated backups or restore tests.

## C. Gaps in both systems
- Monitoring, error tracking and uptime alerts
- Automated, tested, off-site backups
- Staging environment and CI/CD
- Structured audit log for every change (who, what, old value, new value)
- Data-protection controls for children's data: retention rules, consent records, export and delete on request
- Accessibility (WCAG 2.2 AA) and mobile-first design
- Documented runbooks (deploy, rollback, restore, incident)

## D. How the new system addresses these
| Weakness | Target approach |
|---|---|
| Raw SQL, no ORM | Eloquent, Form Requests, Policies |
| Runtime schema changes | Versioned migrations, deploy time only |
| Per-feature CSRF | Laravel middleware on every write route |
| Files for sessions and limits | Database sessions and the Laravel rate limiter |
| Login hardening | Fortify: 2FA, throttling, email verification, password rules; no default admin |
| Ad hoc roles | spatie/laravel-permission and Policies, tested with a permission matrix |
| No tests | Pest tests and GitHub Actions on every push |
| Manual deploy | CI build, tagged releases, `php artisan migrate` on deploy, rollback plan |
| No monitoring | Error tracking, uptime check, scheduled backup job |
| Sheets as database | MySQL with foreign keys, indexes and constraints |
| Weak audit | Model-level audit log for grade, student and fee changes |
| UI quality | Inertia, React, shadcn/ui and Tailwind with an accessible design system |
