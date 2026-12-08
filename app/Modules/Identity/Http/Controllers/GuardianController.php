<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Actions\LinkGuardianAction;
use App\Modules\Identity\Actions\StoreGuardianAction;
use App\Modules\Identity\Actions\UpdateGuardianAction;
use App\Modules\Identity\Exceptions\GuardianMatchException;
use App\Modules\Identity\Http\Requests\StoreGuardianRequest;
use App\Modules\Identity\Http\Requests\UpdateGuardianRequest;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GuardianController extends Controller
{
    use AuthorizesRequests;

    public function edit(Guardian $guardian): Response
    {
        $this->authorize('update', $guardian);

        return Inertia::render('guardians/edit', [
            'guardian' => $guardian,
        ]);
    }

    public function store(StoreGuardianRequest $request, StoreGuardianAction $action, LinkGuardianAction $linkAction): RedirectResponse
    {
        $validated = $request->validated();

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
                ]);
        }

        if (! empty($validated['student_id'])) {
            /** @var Student $student */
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
