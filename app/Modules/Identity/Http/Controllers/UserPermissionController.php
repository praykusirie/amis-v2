<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\ResetUserPermissionsAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Http\Requests\GrantPermissionRequest;
use App\Modules\Identity\Http\Requests\ResetPermissionsRequest;
use App\Modules\Identity\Http\Requests\RevokePermissionRequest;
use Closure;
use Illuminate\Http\RedirectResponse;

class UserPermissionController extends Controller
{
    use ConfirmsPassword;

    public function grant(GrantPermissionRequest $request, User $staff): RedirectResponse
    {
        if ($request->isSensitive() && ! $this->passwordRecentlyConfirmed($request)) {
            return redirect()->guest(route('password.confirm'));
        }

        return $this->change('Permission granted.', fn () => (new GrantPermissionAction)->execute(
            $request->user(), $staff, $request->validated('permission'), $request->validated('reason'), $request->validated('version'),
        ));
    }

    public function revoke(RevokePermissionRequest $request, User $staff): RedirectResponse
    {
        return $this->change('Permission revoked.', fn () => (new RevokePermissionAction)->execute(
            $request->user(), $staff, $request->validated('permission'), $request->validated('reason'), $request->validated('version'),
        ));
    }

    public function reset(ResetPermissionsRequest $request, User $staff): RedirectResponse
    {
        return $this->change('Reset to role defaults.', fn () => (new ResetUserPermissionsAction)->execute(
            $request->user(), $staff, $request->validated('reason'), $request->validated('version'),
        ));
    }

    private function change(string $message, Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['permission' => $e->getMessage()]);
        }

        return back()->with('message', $message);
    }
}
