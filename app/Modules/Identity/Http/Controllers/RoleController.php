<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\CreateRoleAction;
use App\Modules\Identity\Actions\DeleteRoleAction;
use App\Modules\Identity\Actions\UpdateRoleAction;
use App\Modules\Identity\Http\Requests\DeleteRoleRequest;
use App\Modules\Identity\Http\Requests\StoreRoleRequest;
use App\Modules\Identity\Http\Requests\UpdateRoleRequest;
use App\Modules\Identity\Support\RoleRuleViolation;
use Illuminate\Http\RedirectResponse;

/** Create, edit and delete custom roles. Every rule lives in the Actions; this only maps a refusal onto the form field. */
class RoleController extends Controller
{
    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['label', 'description', 'level', 'managers_may_assign', 'permissions']);

        try {
            (new CreateRoleAction)->execute($request->user(), $data, $request->validated('reason'));
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()])->withInput();
        }

        return redirect()->route('identity.role-permissions.index')->with('message', 'Role created.');
    }

    public function update(UpdateRoleRequest $request, string $role): RedirectResponse
    {
        $data = $request->safe()->only(['label', 'description', 'level', 'managers_may_assign', 'permissions']);

        try {
            (new UpdateRoleAction)->execute($request->user(), $role, $data, $request->validated('reason'), $request->validated('version'));
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()])->withInput();
        }

        return redirect()->route('identity.role-permissions.index')->with('message', 'Role saved.');
    }

    public function destroy(DeleteRoleRequest $request, string $role): RedirectResponse
    {
        try {
            (new DeleteRoleAction)->execute($request->user(), $role, $request->validated('reason'));
        } catch (RoleRuleViolation $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('identity.role-permissions.index')->with('message', 'Role deleted.');
    }
}
