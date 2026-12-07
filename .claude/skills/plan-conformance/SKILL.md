---
name: plan-conformance
description: Use on every AMIS v2 task that has an approved plan. Turns the plan into numbered requirements, builds test-first, then loops a fresh review until implementation equals plan.
---

# Plan-conformance loop

Goal: the code matches the approved plan exactly, in as few rounds as possible. The plan is the contract. Do only what it says.

## 0. Read first (no edits)
- The approved plan message and the docs it names (`docs/01-prd.md`, `02-design.md`, `03-plan.md`).
- `docs/06-lessons.md` if it exists (past mistakes; each line is a rule).
- v1 evidence the plan cites. Never open real data dumps.

## 1. Requirement table
Turn the plan into numbered rows R1..Rn before any code. Put the table in the PR description.

| ID | Requirement (copied from the plan) | Source (plan line / v1 file / user decision) | Proof (test name or command) | Status |

Rules:
- Copy every value verbatim from the plan: dates, names, permission lists, class lists. If a value is not in the plan, STOP and ask. Never invent data, defaults or dates.
- One row per behaviour, including "must refuse" cases and out-of-scope items ("not built here").
- Anything you add that the plan does not list goes in a separate "Additions" list, marked NEW, for approval.

## 2. Build, test first
- Write a failing test per row first. For seeded data, assert the exact seeded values.
- Implement the smallest change that passes. Do not touch files outside the task.
- Run, and show the output of: targeted tests, `vendor/bin/pint --dirty`, PHPStan, `npm run lint`, `npm run types` (only what you changed).
- Do not change an existing test to fit your code. If an old test must change, say why and show the diff. Never weaken an assertion.

## 3. Conformance loop (the part that saves tokens)
Repeat, maximum 3 rounds:
1. Start a fresh read-only reviewer (the `code-reviewer` agent) with: the plan, the requirement table, the diff. Ask only: which rows are missing, different or unproven; which values are invented; which pre-flight items below fail. Skip style.
2. Fix every gap. Add a test for each one.
3. Re-run the checks. Update the table.
Stop when a round finds zero gaps. After round 3 with gaps left, stop and report them. Do not loop further.

## 4. Pre-flight checklist (defects we have already hit)
- [ ] Seed, fixture or default value that is not in the plan or v1 (dates, names, lists).
- [ ] Re-running a seeder overwrites an admin's choice. Create-if-missing only, with a test.
- [ ] Authorization only in the controller or Form Request. Policy must also be checked inside the Action, with section scope (super_admin and admin exempt from section checks).
- [ ] State change or "current" pointer checked outside the transaction, or without a row lock.
- [ ] Action throws, controller does not catch: the user gets a 500 instead of a validation error.
- [ ] Permission key or table added beyond the plan, not listed as an addition.
- [ ] A user-visible rule from the plan has no test for its refusal case.
- [ ] Docs or plan text contradicts the code.
- [ ] Report says "passes" without output, or claims something you did not run.
- [ ] Work outside the task.

## 5. Learn from every correction
When the reviewer or the human finds a defect, append one line to `docs/06-lessons.md`: `pattern -> rule -> test that guards it`. If a rule can never have exceptions, tell the human it should become a hook or CI check. Do not edit CLAUDE.md yourself.

## 6. Final report (short)
- Requirement table with final status.
- Command outputs.
- Additions and deviations, each with a reason.
- What you did not verify.
Do not merge. The human merges.
