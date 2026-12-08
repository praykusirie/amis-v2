# AMIS v2 – Security Checklist

Run through this before merging each phase (with the `security-auditor` agent) and fully before go-live.

## Access control
- [ ] Every route is inside `auth` (and `verified`) middleware except login, reset and signed links.
- [ ] Every controller action calls a Policy/Gate; route-model binding never skips it (no IDOR).
- [ ] Section scoping enforced in queries (global scope or policy), tested.
- [ ] Parents can only reach their own children's data; tested with two parent accounts.
- [ ] Exam papers are never reachable by parents; downloads logged.
- [ ] Permission-matrix test covers every role × ability.

## Authentication
- [ ] Login, reset and 2FA routes rate-limited.
- [ ] 2FA mandatory for admin and super_admin; optional for all other roles (heads, teachers, etc.).
- [ ] Password rules: `Password::min(10)->uncompromised()`.
- [ ] Session lifetime set, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, regenerate on login.
- [ ] No default or seeded real accounts in production; first admin via artisan command.

## Input and output
- [ ] Form Request on every write; `$fillable` on every model; no `$guarded = []`.
- [ ] No `DB::raw`/`whereRaw`/`selectRaw` with user input.
- [ ] No `dangerouslySetInnerHTML`; no `{!! !!}` in Blade (PDF templates included).
- [ ] Uploads: allowed MIME + extension list, max size, random file names, `private` disk.
- [ ] Downloads via authorized controller or `URL::temporarySignedRoute`.
- [ ] CSV/XLSX exports escape formulas (`=`, `+`, `-`, `@` prefixes).

## Transport and headers
- [ ] HTTPS only (redirect + HSTS).
- [ ] CSP, X-Frame-Options DENY/SAMEORIGIN, X-Content-Type-Options, Referrer-Policy, Permissions-Policy.
- [ ] `APP_DEBUG=false`, `APP_ENV=production` on the server.

## Secrets and config
- [ ] `.env` outside the web root (document root = `public/`), never committed.
- [ ] Separate DB user for the app; migrations run with a deploy user if possible.
- [ ] API keys (RodSMS, mail) with least privilege; rotate if exposed.

## Dependencies
- [ ] `composer audit` and `npm audit --omit=dev` in CI fail the build on high/critical.
- [ ] Lock files committed; new packages reviewed (real, maintained, needed).

## Data protection (children's data)
- [ ] Audit log for marks, reports, students, fees, permissions (who, when, before, after).
- [ ] Logs contain IDs, not names, phones or emails.
- [ ] Nightly DB + file backups off the server; restore tested every term.
- [ ] Retention rules for leavers; export/delete on request.
- [ ] No real data in local dev, staging uses anonymised data.

## AI-assisted development
- [ ] `.claude/settings.json` deny rules and `guard.mjs` hook present and tested.
- [ ] Every diff reviewed (code-reviewer agent + human) before merge.
- [ ] No secrets pasted into Claude sessions.
