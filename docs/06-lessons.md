# Lessons learned

Each line: pattern → rule → test that guards it.

- Missing `use` import for a return-type class (e.g. `HasMany`) resolves to the current namespace and throws `TypeError` at runtime — always import every return type, even Eloquent relation types → `Section::yearGroups()` returns `HasMany` which requires `use Illuminate\Database\Eloquent\Relations\HasMany` → `test_section_delete_refused_when_year_groups_exist` (calls `yearGroups()->exists()`; fails with `TypeError` without the import)
