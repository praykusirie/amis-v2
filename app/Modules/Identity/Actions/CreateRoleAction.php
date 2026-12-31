<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\RoleLadder;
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

class CreateRoleAction
{
    /** The level an admin picks, mapped on the server; a request never carries a rank. */
    public const LEVEL_RANKS = ['staff' => 10, 'leader' => 30];

    /**
     * Create a custom role. The stored name is a slug of the label and never changes. A new role may hold only what its creator
     * could give (the same rules as editing a role's permissions), and heads and deputies may hand it out only if it is flagged.
     *
     * @param  array{label: string, description?: ?string, level: string, managers_may_assign?: bool, permissions: string[]}  $data
     *
     * @throws RoleRuleViolation
     * @throws AuthorizationException
     */
    public function execute(User $actor, array $data, string $reason): Role
    {
        $role = DB::transaction(function () use ($actor, $data, $reason) {
            Gate::forUser($actor)->authorize('create', RoleSetting::class);

            // Counted under a lock so two creators cannot both take the last place.
            if (RoleSetting::query()->where('is_system', false)->lockForUpdate()->count() >= RoleNameRules::MAX_CUSTOM_ROLES) {
                throw new RoleRuleViolation('There are already '.RoleNameRules::MAX_CUSTOM_ROLES.' custom roles. Delete one you no longer use first.', 'label');
            }

            $label = RoleNameRules::cleanLabel($data['label']);
            $slug = RoleNameRules::slug($label);
            RoleNameRules::assertNotReserved($slug);
            RoleNameRules::assertUnique($label, $slug);

            $permissions = array_values(array_unique($data['permissions']));
            if (array_diff($permissions, Permission::pluck('name')->all()) !== []) {
                throw new RoleRuleViolation('Unknown permission name.');
            }

            $rank = self::LEVEL_RANKS[$data['level']] ?? throw new RoleRuleViolation('Choose Staff or Leader.', 'level');
            $this->assertBelowActor($actor, $rank);

            RoleDefaultsRules::assertPermissions($actor, $slug, [], $permissions);

            $flagged = (bool) ($data['managers_may_assign'] ?? false);
            if ($flagged) {
                RoleDefaultsRules::assertFlaggable($permissions);
            }

            try {
                $role = Role::query()->create(['name' => $slug, 'guard_name' => 'web']);
                RoleSetting::create([
                    'role_id' => $role->id,
                    'label' => $label,
                    'label_key' => RoleSettingsBackfill::labelKey($label),
                    'description' => $data['description'] ?? null,
                    'rank' => $rank,
                    'is_system' => false,
                    'managers_may_assign' => $flagged,
                    'created_by_user_id' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new RoleRuleViolation('A role with this name already exists.', 'label');
            }

            $role->syncPermissions(Permission::whereIn('name', $permissions)->get());

            AuditService::log($actor, 'role.created', Role::class, $role->id, null, [
                'role' => $slug,
                'label' => $label,
                'level' => $data['level'],
                'managers_may_assign' => $flagged,
                'permissions' => $permissions,
                'actor_roles' => $actor->getRoleNames()->all(),
                'reason' => $reason,
            ]);

            return $role;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    /** A custom role is always below its creator; super_admin may create at any level offered. */
    public static function assertBelowActor(User $actor, int $rank): void
    {
        if (! $actor->hasRole('super_admin') && app(RoleLadder::class)->rankOfUser($actor) <= $rank) {
            throw new RoleRuleViolation('This level is at or above your own.', 'level');
        }
    }
}
