<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Support\RoleDefaultsRules;
use App\Modules\Identity\Support\RoleNameRules;
use App\Modules\Identity\Support\RoleRuleViolation;
use App\Modules\Identity\Support\RoleSettingsBackfill;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UpdateRoleAction
{
    /**
     * Change a custom role: label, description, level, the "managers may assign" flag and its permissions, in one step.
     * Built-in roles are never edited here (their permissions use the role defaults screen). The stored name never changes.
     *
     * @param  array{label: string, description?: ?string, level: string, managers_may_assign?: bool, permissions: string[]}  $data
     *
     * @throws RoleRuleViolation
     * @throws AuthorizationException
     */
    public function execute(User $actor, string $roleName, array $data, string $reason, ?string $version = null): void
    {
        DB::transaction(function () use ($actor, $roleName, $data, $reason, $version) {
            $role = Role::where('name', $roleName)->lockForUpdate()->firstOrFail();
            $setting = RoleSetting::where('role_id', $role->id)->lockForUpdate()->firstOrFail();

            if ($role->name !== $roleName || $setting->is_system) {
                throw new RoleRuleViolation('Built-in roles cannot be changed here.', 'role');
            }

            Gate::forUser($actor)->authorize('update', $setting);
            app(EffectivePermissionService::class)->assertCurrent($role, $version);

            $label = RoleNameRules::cleanLabel($data['label']);
            RoleNameRules::assertUnique($label, $role->name, $role->id);

            $after = array_values(array_unique($data['permissions']));
            if (array_diff($after, Permission::pluck('name')->all()) !== []) {
                throw new RoleRuleViolation('Unknown permission name.');
            }

            $rank = CreateRoleAction::LEVEL_RANKS[$data['level']] ?? throw new RoleRuleViolation('Choose Staff or Leader.', 'level');
            CreateRoleAction::assertBelowActor($actor, $rank);

            $before = $role->permissions()->pluck('name')->all();
            RoleDefaultsRules::assertPermissions($actor, $role->name, $before, $after);

            $flagged = (bool) ($data['managers_may_assign'] ?? false);
            if ($flagged) {
                RoleDefaultsRules::assertFlaggable($after);
            }

            $was = [
                'label' => $setting->label,
                'rank' => $setting->rank,
                'managers_may_assign' => $setting->managers_may_assign,
                'permissions' => $before,
            ];

            $descriptionChanged = ($data['description'] ?? null) !== $setting->description;

            try {
                $setting->update([
                    'label' => $label,
                    'label_key' => RoleSettingsBackfill::labelKey($label),
                    'description' => $data['description'] ?? null,
                    'rank' => $rank,
                    'managers_may_assign' => $flagged,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new RoleRuleViolation('A role with this name already exists.', 'label');
            }

            $role->syncPermissions(Permission::whereIn('name', $after)->get());

            AuditService::log($actor, 'role.updated', Role::class, $role->id, $was, [
                'role' => $role->name,
                'label' => $label,
                'description_changed' => $descriptionChanged,
                'rank' => $rank,
                'managers_may_assign' => $flagged,
                'permissions' => $after,
                'actor_roles' => $actor->getRoleNames()->all(),
                'reason' => $reason,
            ]);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
