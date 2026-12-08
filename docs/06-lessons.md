# Lessons learned

Each line: pattern → rule → test that guards it.

- Missing `use` import for a return-type class (e.g. `HasMany`) resolves to the current namespace and throws `TypeError` at runtime — always import every return type, even Eloquent relation types → `Section::yearGroups()` returns `HasMany` which requires `use Illuminate\Database\Eloquent\Relations\HasMany` → `test_section_delete_refused_when_year_groups_exist` (calls `yearGroups()->exists()`; fails with `TypeError` without the import)
- Policy role checks without `$user->can('staff.manage')` let admins whose permission is revoked still perform privileged writes — policy must check the permission, not just the role, for staff-scoped abilities → `UserPolicy::deactivate/reactivate` must call `$user->can('staff.manage')` → `test_admin_with_revoked_staff_manage_cannot_deactivate`
- Action authorization was inline role checks only, so the action could be called from outside the HTTP layer without policy enforcement — actions must call `Gate::forUser($actor)->authorize(...)` as the first statement → `DeactivateUserAction`, `ReactivateUserAction`, `ResetTwoFactorAction` → `test_admin_with_revoked_staff_manage_cannot_deactivate`
- Last-active-super_admin count ran outside the transaction, so a concurrent deactivation could pass the guard then race — move the `lockForUpdate` count inside `DB::transaction` before the update → `DeactivateUserAction` → `test_deactivating_last_super_admin_throws`
- `PasswordBroker::createToken()` exists on the concrete class but not on the contract interface — PHPStan on Linux catches this while Windows passes silently; add `@var \Illuminate\Auth\Passwords\PasswordBroker` to narrow the type → `CreateStaffAction`, `ResendSetPasswordAction` → CI PHPStan step
