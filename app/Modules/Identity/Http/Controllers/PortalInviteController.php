<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\IssuePortalInviteAction;
use App\Modules\Identity\Actions\LinkGuardianToStaffUserAction;
use App\Modules\Identity\Actions\RevokePortalInviteAction;
use App\Modules\Identity\Exceptions\PortalInviteException;
use App\Modules\Identity\Http\Requests\IssuePortalInviteRequest;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalInviteController extends Controller
{
    use AuthorizesRequests;

    /** Who has opened an account, who is invited and who is not yet, inside the viewer's own scope. */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PortalInvite::class);
        $user = $request->user();
        $state = in_array($request->query('state'), ['active', 'invited', 'none', 'never'], true) ? (string) $request->query('state') : null;
        $search = trim((string) $request->query('search', ''));

        $scoped = fn (): Builder => Guardian::query()
            ->whereHas('students', fn ($q) => $q->where('students.status', 'active')->visibleTo($user))
            ->when($search !== '', fn ($q) => $q->where('full_name', 'like', '%'.addcslashes($search, '%_\\').'%'));
        $open = fn ($q) => $q->open();

        $counts = [
            'all' => $scoped()->count(),
            'active' => $scoped()->whereNotNull('user_id')->count(),
            'never' => $scoped()->whereHas('portalUser', fn ($q) => $q->whereNull('last_login_at'))->count(),
            'invited' => $scoped()->whereNull('user_id')->whereHas('invites', $open)->count(),
            'none' => $scoped()->whereNull('user_id')->whereDoesntHave('invites', $open)->count(),
        ];

        $rows = $scoped()->with(['portalUser:id,last_login_at'])
            ->withCount(['students as children_count' => fn ($q) => $q->where('students.status', 'active')])
            ->withExists(['invites as invited' => $open])
            ->when($state === 'active', fn ($q) => $q->whereNotNull('user_id'))
            ->when($state === 'never', fn ($q) => $q->whereHas('portalUser', fn ($w) => $w->whereNull('last_login_at')))
            ->when($state === 'invited', fn ($q) => $q->whereNull('user_id')->whereHas('invites', $open))
            ->when($state === 'none', fn ($q) => $q->whereNull('user_id')->whereDoesntHave('invites', $open))
            ->orderBy('full_name')->orderBy('id')->paginate(25)->withQueryString()
            ->through(fn (Guardian $g) => [
                'id' => $g->id,
                'name' => $g->full_name,
                'children' => $g->children_count,
                'has_contact' => $g->email !== null || $g->phone_e164 !== null,
                'state' => $g->user_id !== null ? ($g->portalUser?->last_login_at === null ? 'never' : 'active') : ($g->invited ? 'invited' : 'none'),
                'last_login' => $g->portalUser?->last_login_at?->toIso8601String(),
            ]);

        return Inertia::render('identity/portal-access', ['guardians' => $rows, 'counts' => $counts, 'filters' => ['state' => $state, 'search' => $search]]);
    }

    public function store(IssuePortalInviteRequest $request, Guardian $guardian, IssuePortalInviteAction $action): RedirectResponse
    {
        try {
            ['invite' => $invite, 'secret' => $secret] = $action->execute($guardian, $request->validated('channel'), $request->user());
        } catch (PortalInviteException $e) {
            return back()->withErrors(['portal' => $e->getMessage()]);
        }

        if ($invite->channel === 'email') {
            return back()->with('message', 'Invitation emailed.');
        }

        // Shown once in a dialog, then gone: only its keyed hash is stored.
        return back()->with('message', 'Activation code created. It is shown once.')
            ->with('portal_invite', ['code' => $secret, 'expires_at' => $invite->expires_at->toIso8601String()]);
    }

    public function destroy(Request $request, Guardian $guardian, RevokePortalInviteAction $action): RedirectResponse
    {
        $count = $action->execute($guardian, $request->user());

        return back()->with('message', $count > 0 ? 'Invitation cancelled.' : 'There was no open invitation.');
    }

    public function linkStaff(Request $request, Guardian $guardian, LinkGuardianToStaffUserAction $action): RedirectResponse
    {
        try {
            $action->execute($guardian, $request->user());
        } catch (PortalInviteException $e) {
            return back()->withErrors(['portal' => $e->getMessage()]);
        }

        return back()->with('message', 'Linked to the staff account.');
    }
}
