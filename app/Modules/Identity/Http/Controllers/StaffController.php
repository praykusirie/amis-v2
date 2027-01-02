<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SavedView;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\CreateStaffAction;
use App\Modules\Identity\Actions\DeactivateUserAction;
use App\Modules\Identity\Actions\ReactivateUserAction;
use App\Modules\Identity\Actions\ResendSetPasswordAction;
use App\Modules\Identity\Http\Requests\StoreStaffRequest;
use App\Modules\Identity\Http\Requests\UpdateStaffRequest;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Identity\Notifications\StaffEmailChangedNotification;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Support\PermissionRefusals;
use App\Modules\Identity\Support\SectionsCard;
use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class StaffController extends Controller
{
    use AuthorizesRequests;
    use ConfirmsPassword;

    public function index(Request $request): Response
    {
        // Section leaders without staff.view get the limited list: own sections only.
        $limited = ! $request->user()->can('viewAny', User::class);

        if ($limited) {
            $this->authorize('viewLimitedAny', User::class);
        }

        $query = User::with(['roles', 'staffProfile', 'sections'])->withHasPhoto();

        if ($limited) {
            $sectionIds = $request->user()->sections()->pluck('sections.id');
            $query->whereHas('sections', fn ($q) => $q->whereIn('sections.id', $sectionIds));
        }

        if (! $request->user()->hasRole('super_admin')) {
            $query->withoutRole('super_admin');
        }

        if ($search = (string) $request->string('search')->trim()) {
            $query->where(function ($q) use ($search, $limited) {
                $q->where('name', 'like', "%{$search}%");

                // Searching by email would let a limited viewer probe addresses they cannot see.
                if (! $limited) {
                    $q->orWhere('email', 'like', "%{$search}%");
                }
            });
        }

        if ($role = (string) $request->string('role')->trim()) {
            $query->role($role);
        }

        // Quick-chip counts cover the search, role and section scope but ignore the status filter itself.
        $counts = null;
        if (! $limited) {
            $activeCount = (clone $query)->where('is_active', true)->count();
            $inactiveCount = (clone $query)->where('is_active', false)->count();
            $counts = ['all' => $activeCount + $inactiveCount, 'active' => $activeCount, 'inactive' => $inactiveCount];
        }

        if (! $limited && $request->has('active')) {
            $query->where('is_active', (bool) $request->boolean('active'));
        }

        if ($sectionId = $request->integer('section_id')) {
            $query->whereHas('sections', fn ($q) => $q->where('sections.id', $sectionId));
        }

        // Whitelisted sort; email is hidden from limited viewers, so they cannot sort by it either.
        $sort = (string) $request->query('sort', 'name');
        $sort = in_array($sort, $limited ? ['name'] : ['name', 'email', 'is_active'], true) ? $sort : 'name';
        $direction = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $staff = $query->orderBy($sort, $direction)->orderBy('id')->paginate(25)->withQueryString();

        if ($limited) {
            $staff->through(fn (User $member) => $this->limitedMember($member));
        }

        return Inertia::render('staff/index', [
            'limited' => $limited,
            'staff' => $staff,
            'counts' => $counts,
            'roles' => Role::orderBy('name')->pluck('name'),
            'filters' => $request->only(['search', 'role', 'active', 'section_id', 'sort', 'dir']),
            'canImport' => $request->user()->can('create', [Import::class, 'staff']),
            'savedViews' => SavedView::where('user_id', $request->user()->id)->where('page', 'staff')->orderBy('name')->get(['id', 'name', 'filters']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('staff/create', [
            'roles' => Role::where('name', '!=', 'parent')->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validated();

        if (in_array($validated['role'], ['admin', 'super_admin'], true) && ! $this->passwordRecentlyConfirmed($request)) {
            return redirect()->guest(route('password.confirm'));
        }

        try {
            $user = (new CreateStaffAction)->execute(
                $request->user(),
                ['name' => $validated['name'], 'email' => $validated['email']],
                array_intersect_key($validated, array_flip([
                    'staff_number', 'phone', 'job_title', 'department',
                    'employment_type', 'date_joined',
                    'emergency_contact_name', 'emergency_contact_phone',
                ])),
                $validated['role'],
                $validated['section_ids'] ?? [],
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['role' => $e->getMessage()]);
        }

        return redirect()->route('staff.show', $user)->with('status', 'Staff member created. A set-password email has been sent.');
    }

    public function show(Request $request, User $staff, EffectivePermissionService $permissions): Response
    {
        $actor = $request->user();
        $limited = ! $actor->can('view', $staff);

        if ($limited) {
            $this->authorize('viewLimited', $staff);
        }

        $staff->load(['roles', 'staffProfile', 'sections']);

        $props = [
            'limited' => $limited,
            'staff' => $limited ? $this->limitedMember($staff) : $staff,
            'hasPhoto' => filled($staff->staffProfile?->photo_path),
            'accessHistory' => $this->accessHistory($staff),
            'assignableRoles' => Role::orderBy('id')->pluck('name')
                ->filter(fn (string $role) => $actor->can('changeRole', [$staff, $role])
                    && ($role !== 'super_admin' || $actor->hasRole('super_admin')))
                ->values(),
            'permissionVersion' => $permissions->userVersion($staff),
            'canManage' => ! $limited && $actor->can('staff.manage'),
            'canManageUserPermissions' => false,
            'permissionPanelNote' => PermissionRefusals::panelNote($actor, $staff),
            ...SectionsCard::forViewer($actor, $staff),
        ];

        // Heads and deputies see the limited profile but may manage the extra permissions of people below them (staff.permissions.grant_below).
        if (! $staff->hasRole('super_admin') && $actor->can('managePermissions', $staff)) {
            $props['canManageUserPermissions'] = true;
            $props['permissionCatalog'] = config('permissions_catalog.modules');
            $props['permissionDescriptions'] = config('permissions_catalog.descriptions');
            $props['pinnedPermissions'] = config('permissions_catalog.pinned');
            $props['viewerIsSuperAdmin'] = $actor->hasRole('super_admin');
            $props['viewerIsAdmin'] = $actor->hasAnyRole(['super_admin', 'admin']);
            $props['userPermissionSources'] = $permissions->describeForUser($staff);
            $props['sensitivePermissions'] = [...config('permissions_catalog.pinned'), ...config('permissions_catalog.sensitive')];
            $props['permissionRefusals'] = PermissionRefusals::forPanel($actor, $staff, array_keys($props['userPermissionSources']));
        }

        return Inertia::render('staff/show', $props);
    }

    /**
     * Only what a section leader may see. Add fields here deliberately.
     *
     * @return array<string, mixed>
     */
    private function limitedMember(User $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'roles' => $member->getRoleNames()->map(fn (string $name) => ['name' => $name])->values(),
            'sections' => $member->sections->map->only(['id', 'name'])->values(),
            'staff_profile' => ['job_title' => $member->staffProfile?->job_title],
            'has_photo' => filled($member->staffProfile?->photo_path),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function accessHistory(User $staff): array
    {
        return AuditEvent::where('entity_type', User::class)
            ->where('entity_id', (string) $staff->id)
            ->whereIn('action', ['role.assigned', 'role.removed', 'permission.granted', 'permission.revoked', 'permission.reset_to_defaults'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'actor' => $event->actor_name,
                'action' => $event->action,
                'detail' => $event->after_json['role_added']
                    ?? $event->after_json['role_removed']
                    ?? $event->after_json['permission']
                    ?? null,
                'reason' => $event->after_json['reason'] ?? null,
                'at' => $event->created_at?->toISOString(),
            ])
            ->values()
            ->all();
    }

    public function edit(User $staff): Response
    {
        $this->authorize('update', $staff);

        $staff->load(['roles', 'staffProfile', 'sections']);

        return Inertia::render('staff/edit', [
            'staff' => $staff,
            'canChangeEmail' => request()->user()->can('staff.manage'),
        ]);
    }

    public function update(UpdateStaffRequest $request, User $staff): RedirectResponse
    {
        $validated = $request->validated();
        $actor = $request->user();
        $oldEmail = $staff->email;

        DB::transaction(function () use ($actor, $staff, $validated) {
            $before = ['name' => $staff->name, 'email' => $staff->email];

            $staff->fill([
                'name' => $validated['name'],
                'email' => $validated['email'],
            ])->save();

            $profileData = array_intersect_key($validated, array_flip([
                'staff_number', 'phone', 'job_title', 'department',
                'employment_type', 'date_joined',
                'emergency_contact_name', 'emergency_contact_phone',
            ]));

            if ($staff->staffProfile) {
                $staff->staffProfile->update($profileData);
            } else {
                StaffProfile::create(array_merge(['user_id' => $staff->id], $profileData));
            }

            AuditService::log(
                $actor,
                'staff.updated',
                User::class,
                $staff->id,
                $before,
                ['name' => $staff->name, 'email' => $staff->email],
            );
        });

        if ($oldEmail !== $staff->email) {
            Notification::route('mail', $oldEmail)
                ->notify(new StaffEmailChangedNotification($staff->name, $staff->email));
        }

        return redirect()->route('staff.show', $staff)->with('status', 'Staff member updated.');
    }

    public function deactivate(Request $request, User $staff): RedirectResponse
    {
        $this->authorize('deactivate', $staff);

        try {
            (new DeactivateUserAction)->execute($request->user(), $staff);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', 'Account deactivated.');
    }

    public function reactivate(Request $request, User $staff): RedirectResponse
    {
        $this->authorize('reactivate', $staff);

        try {
            (new ReactivateUserAction)->execute($request->user(), $staff);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', 'Account reactivated.');
    }

    public function resendSetPassword(Request $request, User $staff): RedirectResponse
    {
        $this->authorize('update', $staff);

        try {
            (new ResendSetPasswordAction)->execute($request->user(), $staff);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', 'Set-password email resent.');
    }
}
