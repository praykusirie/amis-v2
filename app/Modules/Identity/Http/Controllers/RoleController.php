<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\CreateRoleAction;
use App\Modules\Identity\Actions\DeleteRoleAction;
use App\Modules\Identity\Actions\UpdateRoleAction;
use App\Modules\Identity\Http\Requests\DeleteRoleRequest;
use App\Modules\Identity\Http\Requests\StoreRoleRequest;
use App\Modules\Identity\Http\Requests\UpdateRoleRequest;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use App\Modules\Identity\Support\RoleListing;
use App\Modules\Identity\Support\RoleNameRules;
use App\Modules\Identity\Support\RoleRuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/** Create, edit and delete custom roles. Every rule lives in the Actions; this only maps a refusal onto the form field. */
class RoleController extends Controller
{
    public function index(Request $request, RoleListing $listing): Response
    {
        Gate::authorize('viewAny', RoleSetting::class);
        $rows = $listing->rows($request->user());

        return Inertia::render('identity/roles/index', [
            'roles' => $rows,
            'canCreate' => $request->user()->can('create', RoleSetting::class),
            'customRoleLimit' => RoleNameRules::MAX_CUSTOM_ROLES,
        ]);
    }

    public function create(Request $request, EffectivePermissionService $versions): Response
    {
        Gate::authorize('create', RoleSetting::class);

        return Inertia::render('identity/roles/form', [
            'mode' => 'create',
            'role' => null,
            'startFrom' => $request->string('from')->toString() ?: null,
            ...$this->formProps($request, $versions),
        ]);
    }

    public function edit(Request $request, RoleListing $listing, EffectivePermissionService $versions, string $role): Response
    {
        Gate::authorize('viewAny', RoleSetting::class);
        $custom = $listing->custom($request->user(), $role);
        abort_if($custom === null, 404);

        return Inertia::render('identity/roles/form', [
            'mode' => 'edit',
            'role' => $custom,
            'startFrom' => null,
            ...$this->formProps($request, $versions),
        ]);
    }

    /**
     * What both forms need: the permission catalog, the lock lists the lock rules read, and every role below the viewer to copy from.
     *
     * @return array<string, mixed>
     */
    private function formProps(Request $request, EffectivePermissionService $versions): array
    {
        $actor = $request->user();
        $ladder = app(RoleLadder::class);
        $rank = $ladder->rankOfUser($actor);

        return [
            'roles' => Role::with('permissions')->orderBy('id')->get()
                ->filter(fn (Role $r) => $r->name !== 'super_admin' && ($actor->hasRole('super_admin') || $ladder->rankOfRole($r->name) < $rank))
                ->map(fn (Role $r) => [
                    'name' => $r->name,
                    'permissions' => $r->permissions->pluck('name')->values()->all(),
                    'version' => $versions->roleVersion($r),
                    'editable' => false,
                ])->values()->all(),
            'catalog' => config('permissions_catalog.modules'),
            'descriptions' => config('permissions_catalog.descriptions'),
            'superAdminOnlyPermissions' => config('permissions_catalog.two_factor_when_granted'),
            'viewerIsSuperAdmin' => $actor->hasRole('super_admin'),
            'viewerIsAdmin' => $actor->hasAnyRole(['super_admin', 'admin']),
            'sensitivePermissions' => config('permissions_catalog.sensitive'),
            'pinnedPermissions' => config('permissions_catalog.pinned'),
            'adminFloorPermissions' => config('permissions_catalog.admin_floor'),
        ];
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['label', 'description', 'level', 'managers_may_assign', 'permissions']);

        try {
            (new CreateRoleAction)->execute($request->user(), $data, $request->validated('reason'));
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()])->withInput();
        }

        return redirect()->route('identity.roles.index')->with('message', 'Role created.');
    }

    public function update(UpdateRoleRequest $request, string $role): RedirectResponse
    {
        $data = $request->safe()->only(['label', 'description', 'level', 'managers_may_assign', 'permissions']);

        try {
            (new UpdateRoleAction)->execute($request->user(), $role, $data, $request->validated('reason'), $request->validated('version'));
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()])->withInput();
        }

        return redirect()->route('identity.roles.index')->with('message', 'Role saved.');
    }

    public function destroy(DeleteRoleRequest $request, string $role): RedirectResponse
    {
        try {
            (new DeleteRoleAction)->execute($request->user(), $role, $request->validated('reason'));
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('identity.roles.index')->with('message', 'Role deleted.');
    }
}
