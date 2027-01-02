<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * What the Roles screens show a viewer. A role appears only when the viewer stands above it (hidden means hidden: an admin does
 * not see the admin or super_admin rows), and the number of holders is shown only for roles the viewer may manage.
 */
class RoleListing
{
    public function __construct(private readonly RoleLadder $ladder, private readonly EffectivePermissionService $versions) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(User $viewer): array
    {
        $holders = DB::table('model_has_roles')->pluck('role_id')->countBy();
        $settings = RoleSetting::query()->get()->keyBy('role_id');
        $viewerIsSuper = $viewer->hasRole('super_admin');
        $viewerRank = $this->ladder->rankOfUser($viewer);

        return Role::query()->with('permissions')->orderBy('id')->get()
            ->filter(fn (Role $role) => $viewerIsSuper || $this->ladder->rankOfRole($role->name) < $viewerRank)
            ->map(function (Role $role) use ($settings, $holders, $viewerIsSuper, $viewerRank): array {
                $setting = $settings->get($role->id);
                $isSystem = $setting->is_system ?? true;

                return [
                    'name' => $role->name,
                    'label' => $setting->label ?? ucfirst(str_replace('_', ' ', $role->name)),
                    'description' => $setting?->description,
                    'rank' => $setting->rank ?? $this->ladder->rankOfRole($role->name),
                    'is_system' => $isSystem,
                    'managers_may_assign' => (bool) ($setting->managers_may_assign ?? false),
                    'holders' => (int) ($holders[$role->id] ?? 0),
                    'permission_count' => $role->permissions->count(),
                    'can_edit_permissions' => $role->name !== 'super_admin' && ($viewerIsSuper || $this->ladder->rankOfRole($role->name) < $viewerRank),
                    'can_edit' => ! $isSystem,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * One custom role for the edit page, or null when it is not a custom role the viewer may edit.
     *
     * @return array<string, mixed>|null
     */
    public function custom(User $viewer, string $name): ?array
    {
        $role = Role::query()->where('name', $name)->with('permissions')->first();
        $setting = $role === null ? null : RoleSetting::where('role_id', $role->id)->first();

        if ($role === null || $setting === null || $setting->is_system || ! $viewer->can('update', $setting)) {
            return null;
        }

        return [
            'name' => $role->name,
            'label' => $setting->label,
            'description' => $setting->description,
            'level' => $setting->rank >= 30 ? 'leader' : 'staff',
            'managers_may_assign' => $setting->managers_may_assign,
            'permissions' => $role->permissions->pluck('name')->values()->all(),
            'version' => $this->versions->roleVersion($role),
            'holders' => DB::table('model_has_roles')->where('role_id', $role->id)->count(),
        ];
    }
}
