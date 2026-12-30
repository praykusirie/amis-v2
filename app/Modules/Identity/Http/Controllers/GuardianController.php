<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Actions\LinkGuardianAction;
use App\Modules\Identity\Actions\StoreGuardianAction;
use App\Modules\Identity\Actions\UpdateGuardianAction;
use App\Modules\Identity\Exceptions\GuardianMatchException;
use App\Modules\Identity\Http\Requests\StoreGuardianRequest;
use App\Modules\Identity\Http\Requests\UpdateGuardianRequest;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GuardianController extends Controller
{
    use AuthorizesRequests;

    public function edit(Request $request, Guardian $guardian): Response
    {
        $this->authorize('update', $guardian);
        $user = $request->user();
        $canInvite = Gate::forUser($user)->allows('issue', [PortalInvite::class, $guardian]);
        $account = $guardian->user_id === null ? null : User::find($guardian->user_id, ['id', 'last_login_at']);

        return Inertia::render('guardians/edit', [
            'guardian' => $guardian,
            // Never the email, phone or any secret: only the state and what the viewer may do.
            'portal' => [
                'state' => $account !== null ? ($account->last_login_at === null ? 'never' : 'active') : ($guardian->invites()->open()->exists() ? 'invited' : 'none'),
                'last_login' => $account?->last_login_at?->toIso8601String(),
                'can_invite' => $canInvite,
                'email_enabled' => (bool) config('portal.invite_email'),
                'can_link_staff' => $guardian->user_id === null && Gate::forUser($user)->allows('linkStaff', [PortalInvite::class, $guardian])
                    && $guardian->email !== null && User::where('email', $guardian->email)->exists(),
            ],
        ]);
    }

    public function store(StoreGuardianRequest $request, StoreGuardianAction $action, LinkGuardianAction $linkAction): RedirectResponse
    {
        $validated = $request->validated();
        $student = null;

        // Pre-authorize the link before creating the guardian so we don't
        // create an unlinked orphan when the user can't link to the student.
        if (! empty($validated['student_id'])) {
            $student = Student::findOrFail($validated['student_id']);
            $this->authorize('linkStudent', [Guardian::class, $student]);
        }

        try {
            $guardian = $action->execute($validated, $request->user());
        } catch (GuardianMatchException $e) {
            return redirect()->back()
                ->withErrors(['match' => $e->getMessage()])
                ->with('guardian_match', [
                    'id' => $e->getMatchId(),
                    'name' => $e->getMatchName(),
                    'masked_phone' => $e->getMaskedPhone(),
                    'masked_email' => $e->getMaskedEmail(),
                    'can_sign_in' => Guardian::whereKey($e->getMatchId())->whereNotNull('user_id')->exists(),
                ]);
        }

        if ($student !== null) {
            $linkAction->execute($student, $guardian, [
                'relation' => $validated['relation'] ?? 'Parent/Guardian',
                'is_primary' => $validated['is_primary'] ?? false,
                'receive_reports' => $validated['receive_reports'] ?? true,
            ], $request->user());

            return to_route('students.show', $student)->with('message', 'Guardian added and linked.');

        }

        return redirect()->back()->with('message', 'Guardian added.');
    }

    public function update(UpdateGuardianRequest $request, Guardian $guardian, UpdateGuardianAction $action): RedirectResponse
    {
        $action->execute($guardian, $request->validated(), $request->user());

        return redirect()->back()->with('message', 'Guardian updated.');
    }
}
