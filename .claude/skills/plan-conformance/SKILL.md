---
name: plan-conformance
description: Applies to every task with an approved plan (AMIS v2). Turns the plan into numbered requirements, builds test-first, then loops a fresh review until implementation equals plan.
---

# Plan-conformance loop

Goal: the code matches the approved plan exactly, in as few rounds as possible. The plan is the contract. Do only what it says.

## Execution protocol
- Read first, in one batch: CLAUDE.md, the docs the task names, the sibling code you will copy, and docs/06-lessons.md. Never open .env or any data dump.
- Post ONE plan with the R-table and the v1 check, citing only files or tables you actually read. Ask all questions in that same message. Then wait for approval.
- Before implementation, verify the R-table against the approved plan: every verifiable assertion in the plan (values, refusal cases, "not built here") has an R-row, and no requirement was rewritten into an easier one. List every gap and ask; do not fill a gap silently.
- After approval, work without stopping to ask, with one exception: if a DATA value is not in the plan (seed dates, amounts, names, counts, thresholds), stop and ask. For implementation choices only that are unclear and not covered by the plan, choose the safest reading and record it under "Decisions I made" in the report. Do not add anything not in the R-table; list it under "Additions" for approval.
- Test first, including the refusal case for each requirement. Run only the affected tests while working. Rerun a failed test alone until it passes.
- When every R-row passes tier 1 (the Stop hook's checks), call the code-reviewer agent on the diff against the R-table, fix its findings, and repeat up to three times. Only after a round finds zero gaps, run Pint, PHPStan, lint, types and the whole test suite once. The review comes first so the expensive suite does not run on code that will change.
- If the full suite forces a code change beyond a trivial fix, run one more code-reviewer round before opening the PR.
- Done rule: when every R-row is proven and tier 1 passes, stop exploring and open the PR. Extra ideas go in a "Follow-ups" list in the PR description; do not build them.
- Do not say "done" without evidence for each of these: every R has a file and a proving test; Actions re-check the Policy through Gate::forUser($actor)->authorize(...), with state checks and locks inside the transaction; every change is audited with no secrets; seeders do not overwrite existing data; the docs and screenshots the R-table names exist; the PR description is generated from the diff and names only files that are in it; a v1 check cites a file or table you actually read, never "exists in v1" from memory.
- Report format, nothing else: R-table (requirement, file, test), verified counts, Decisions I made, Additions, Follow-ups, anything skipped and why, any Stop-hook STUCK notice (name the failing check), CI status. Do not tick the plan until CI is green. Do not merge.
- When you hit a new kind of mistake, add one line to docs/06-lessons.md in the same PR.

## 0. Read first (no edits)
- The approved plan message and the docs it names (`docs/01-prd.md`, `02-design.md`, `03-plan.md`).
- `docs/06-lessons.md` if it exists (past mistakes; each line is a rule).
- v1 evidence the plan cites. Never open real data dumps.

## 1. Requirement table
Turn the plan into numbered rows R1..Rn before any code. Put the table in the PR description.

| ID | Requirement (copied from the plan) | Source (plan line / v1 file / user decision) | Proof (test name or command) | Status |

Rules:
- Copy every value verbatim from the plan: dates, names, permission lists, class lists. If a DATA value is not in the plan (seed dates, amounts, names, counts, thresholds), STOP and ask. Never invent data, defaults or dates. For implementation choices only, choose the safest reading and record it under "Decisions I made".
- One row per behaviour, including "must refuse" cases and out-of-scope items ("not built here").
- Anything you add that the plan does not list goes in a separate "Additions" list, marked NEW, for approval.
- Before building, compare the table with the plan once more: every verifiable assertion has a row, none was reworded to be easier to satisfy. Report gaps and wait.

## 2. Build, test first
- Write a failing test per row first. For seeded data, assert the exact seeded values.
- Implement the smallest change that passes. Do not touch files outside the task.
- While working, run only the affected tests; rerun a failed test alone until it passes. Run Pint, PHPStan, lint, types and the whole test suite once, after the conformance loop in section 3 ends, and show the output.
- Checkpoints: after each group of R-rows is done and passes tier 1, append a short note to `.claude/notes/<task-id>.md` (git-ignored): what changed, which test proves it, what remains. A new session resumes from that file. The final R-table goes in the PR description.
- Do not change an existing test to fit your code. If an old test must change, say why and show the diff. Never weaken an assertion.

## 3. Conformance loop (the part that saves tokens)
Repeat, maximum 3 rounds:
1. Start a fresh read-only reviewer (the `code-reviewer` agent) with: the plan, the requirement table, the diff. Ask only: which rows are missing, different or unproven; which values are invented; which pre-flight items below fail. Skip style.
2. Fix every gap. Add a test for each one.
3. Re-run tier 1 (affected tests, Pint, PHPStan). Update the table.
Stop when a round finds zero gaps. After round 3 with gaps left, stop and report them. Do not loop further. Then run the full checks once (section 2), and open the PR (done rule above).

## 4. Pre-flight checklist (defects we have already hit)
- [ ] A new page was added without a sidebar entry and nav-route test in the same PR. Add the entry to `resources/js/config/navigation.ts` under the correct group with `keywords` (synonyms a user would type to find it). Add the routeName — and any children's routeNames — to `test_all_navigation_route_names_exist` in `tests/Feature/AppShellTest.php`.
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
Use the report format in "Execution protocol" above.
Do not merge. The human merges.
