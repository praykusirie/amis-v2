<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ChangeRoleDefaultsAction;
use App\Modules\Identity\Http\Requests\ChangeRoleDefaultsRequest;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use App\Modules\Identity\Support\RoleRuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RolePermissionController extends Controller
{
    public function index(Request $request, EffectivePermissionService $permissions): Response
    {
        Gate::authorize('roles.manage');
        $actor = $request->user();

        $settings = RoleSetting::query()->get(['role_id', 'label', 'description', 'rank', 'managers_may_assign'])->keyBy('role_id');
        $ladder = app(RoleLadder::class);

        return Inertia::render('identity/role-permissions', [
            'roles' => Role::with('permissions')->orderBy('id')->get()->map(fn (Role $role) => [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
                'version' => $permissions->roleVersion($role, $settings),
                // super_admin is never editable, and nobody but super_admin edits a role at or above their own level.
                'editable' => $role->name !== 'super_admin' && ($actor->hasRole('super_admin') || $ladder->rankOfUser($actor) > $ladder->rankOfRole($role->name)),
            ]),
            'catalog' => config('permissions_catalog.modules'),
            'descriptions' => config('permissions_catalog.descriptions'),
            'superAdminOnlyPermissions' => config('permissions_catalog.two_factor_when_granted'),
            'viewerIsSuperAdmin' => $actor->hasRole('super_admin'),
            'viewerIsAdmin' => $actor->hasAnyRole(['super_admin', 'admin']),
            'sensitivePermissions' => config('permissions_catalog.sensitive'),
            'pinnedPermissions' => config('permissions_catalog.pinned'),
            'adminFloorPermissions' => config('permissions_catalog.admin_floor'),
        ]);
    }

    public function update(ChangeRoleDefaultsRequest $request, string $role): RedirectResponse
    {
        try {
            (new ChangeRoleDefaultsAction)->execute(
                $request->user(),
                $role,
                $request->validated('permissions'),
                $request->validated('reason'),
                $request->validated('version'),
            );
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['permissions' => $e->getMessage()]);
        }

        return back()->with('message', 'Role permissions saved.');
    }
}
