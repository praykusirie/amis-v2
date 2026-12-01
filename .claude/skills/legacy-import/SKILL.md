---
name: legacy-import
description: Rules for writing the v1 (MariaDB) and primary Google Sheet import commands into v2. Use when working on Phase 13 or any legacy data mapping.
---
# Legacy import rules

- Source schemas: `docs/legacy/v1_schema_structure_only.sql` (structure only). Never ask for or open a
  data dump inside this repo; real data is imported only on the machine that runs the command.
- v1 is read through a second DB connection named `legacy` (read-only user).
- Commands: `legacy:import-v1` and `legacy:import-primary {xlsx}`. Both support `--dry-run`, are
  idempotent (upsert on legacy IDs stored in `legacy_refs`), and print a reconciliation table:
  source rows, imported, skipped, with reasons.
- Mapping rules:
  - `students` + `tbl_students` → one student (match on admission_no).
  - Text `academic_year`/`term` → IDs.
  - `parent_accounts` → `users` with role parent; keep the bcrypt `password_hash`; link via guardians.
  - Siblings: match parents by email, then phone, across v1 and primary.
  - Skip `test_mark_batches`, `test_mark_rows`.
  - Primary DOB: day-first text `dd/mm/yyyy` → parse with `Carbon::createFromFormat('d/m/Y', ...)`.
  - Files (photos, signatures, exam PDFs, homework) copied to private storage; record missing files.
- Never log personal data in import output; log IDs and counts only.
