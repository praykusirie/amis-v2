<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\RemoveRoleAction;
use App\Modules\Identity\Http\Requests\RoleAssignmentRequest;
use Closure;
use Illuminate\Http\RedirectResponse;

class UserRoleController extends Controller
{
    use ConfirmsPassword;

    public function store(RoleAssignmentRequest $request, User $staff): RedirectResponse
    {
        return $this->change($request, ['admin', 'super_admin'], 'Role assigned.', fn () => (new AssignRoleAction)->execute(
            $request->user(), $staff, $request->roleName(), $request->validated('reason'), $request->validated('version'),
        ));
    }

    public function destroy(RoleAssignmentRequest $request, User $staff, string $role): RedirectResponse
    {
        return $this->change($request, ['super_admin'], 'Role removed.', fn () => (new RemoveRoleAction)->execute(
            $request->user(), $staff, $role, $request->validated('reason'), $request->validated('version'),
        ));
    }

    /** @param  string[]  $confirmFor  roles that need a recent password confirmation */
    private function change(RoleAssignmentRequest $request, array $confirmFor, string $message, Closure $action): RedirectResponse
    {
        if (in_array($request->roleName(), $confirmFor, true) && ! $this->passwordRecentlyConfirmed($request)) {
            return redirect()->guest(route('password.confirm'));
        }

        try {
            $action();
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['role' => $e->getMessage()]);
        }

        return back()->with('message', $message);
    }
}
