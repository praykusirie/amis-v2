<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\CreateStaffAction;
use App\Modules\Identity\Actions\DeactivateUserAction;
use App\Modules\Identity\Actions\ReactivateUserAction;
use App\Modules\Identity\Actions\ResendSetPasswordAction;
use App\Modules\Identity\Http\Requests\StoreStaffRequest;
use App\Modules\Identity\Http\Requests\UpdateStaffRequest;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Identity\Notifications\StaffEmailChangedNotification;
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

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $query = User::with(['roles', 'staffProfile', 'sections']);

        if (! $request->user()->hasRole('super_admin')) {
            $query->withoutRole('super_admin');
        }

        if ($search = (string) $request->string('search')->trim()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($role = (string) $request->string('role')->trim()) {
            $query->role($role);
        }

        if ($request->has('active')) {
            $query->where('is_active', (bool) $request->boolean('active'));
        }

        if ($sectionId = $request->integer('section_id')) {
            $query->whereHas('sections', fn ($q) => $q->where('sections.id', $sectionId));
        }

        $staff = $query->orderBy('name')->paginate(25)->withQueryString();

        return Inertia::render('staff/index', [
            'staff' => $staff,
            'roles' => Role::orderBy('name')->pluck('name'),
            'filters' => $request->only(['search', 'role', 'active', 'section_id']),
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

    public function show(User $staff): Response
    {
        $this->authorize('view', $staff);

        $staff->load(['roles', 'staffProfile', 'sections']);

        return Inertia::render('staff/show', [
            'staff' => $staff,
            'canManage' => request()->user()->can('staff.manage'),
        ]);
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
