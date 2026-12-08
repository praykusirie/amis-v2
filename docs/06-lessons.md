# Lessons learned

Each line: pattern → rule → test that guards it.

- Missing `use` import for a return-type class (e.g. `HasMany`) resolves to the current namespace and throws `TypeError` at runtime — always import every return type, even Eloquent relation types → `Section::yearGroups()` returns `HasMany` which requires `use Illuminate\Database\Eloquent\Relations\HasMany` → `test_section_delete_refused_when_year_groups_exist` (calls `yearGroups()->exists()`; fails with `TypeError` without the import)
- PR description claimed a class that is not in the diff → generate the PR description from the diff and name only files that are in it → guard: plan-conformance "Execution protocol" evidence check (no automated test)
- v1 check said "exists in v1" without reading it → cite only a v1 file or table you actually read, never from memory → guard: plan-conformance "Execution protocol" evidence check (no automated test)
- Hand-written `hasRole` checks in Actions → Actions re-check the Policy through `Gate::forUser($actor)->authorize(...)` → guard: plan-conformance "Execution protocol" evidence check plus a refusal test per requirement
- Lock taken before the transaction → take row locks and do state checks inside `DB::transaction` → guard: plan-conformance "Execution protocol" evidence check (no automated test)
- Docs and screenshots listed in the R-table but not delivered → do not say "done" until every doc and screenshot the R-table names exists → guard: plan-conformance "Execution protocol" evidence check (no automated test)
