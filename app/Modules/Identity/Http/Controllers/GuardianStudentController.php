<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\LinkGuardianAction;
use App\Modules\Identity\Http\Requests\LinkGuardianRequest;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GuardianStudentController extends Controller
{
    use AuthorizesRequests;

    public function search(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('view', $student);
        $this->authorize('viewAny', Guardian::class);

        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        $q = $request->input('q');

        // Escape LIKE wildcards to prevent injection via user input
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);

        $guardians = Guardian::where('full_name', 'like', "%{$escaped}%")
            ->orWhere('phone', 'like', "%{$escaped}%")
            ->orWhere('email', 'like', "%{$escaped}%")
            ->limit(10)
            ->get(['id', 'full_name', 'phone', 'email']);

        return response()->json($guardians);
    }

    public function link(LinkGuardianRequest $request, Student $student, LinkGuardianAction $action): RedirectResponse
    {
        $this->authorize('update', $student);
        $this->authorize('create', Guardian::class);

        $guardian = Guardian::findOrFail($request->validated('guardian_id'));

        $action->execute($student, $guardian, $request->validated(), $request->user());

        return to_route('students.show', $student)->with('message', 'Guardian linked.');
    }

    public function unlink(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        $this->authorize('delete', $guardian);

        $actor = $request->user();
        $before = ['guardian_id' => $guardian->id, 'student_id' => $student->id];

        DB::transaction(function () use ($student, $guardian, $actor, $before): void {
            $student->guardians()->detach($guardian->id);
            AuditService::log($actor, 'unlink', 'guardian_student', "{$guardian->id}:{$student->id}", $before, null);
        });

        return to_route('students.show', $student)->with('message', 'Guardian unlinked.');
    }
}
