<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\SetCurrentAcademicYearAction;
use App\Modules\Core\Actions\StoreAcademicYearAction;
use App\Modules\Core\Actions\UpdateAcademicYearAction;
use App\Modules\Core\Http\Requests\StoreAcademicYearRequest;
use App\Modules\Core\Http\Requests\UpdateAcademicYearRequest;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    use AuthorizesRequests;

    public function index(): Response
    {
        $this->authorize('viewAny', AcademicYear::class);

        $years = AcademicYear::withCount('terms')
            ->orderByDesc('start_date')
            ->get();

        return Inertia::render('core/academic-years/index', [
            'academicYears' => $years,
            'canManage' => request()->user()->can('create', AcademicYear::class),
        ]);
    }

    public function show(AcademicYear $academicYear): Response
    {
        $this->authorize('view', $academicYear);

        $academicYear->load(['terms.levelTerms']);

        // One query for the current-term pointer; the level check runs once per level, not per row.
        $user = request()->user();
        $current = CurrentLevelTerm::with('levelTerm.term.academicYear')->get()->keyBy('level');
        $can = [];
        foreach ($academicYear->terms as $term) {
            foreach ($term->levelTerms as $levelTerm) {
                $level = $levelTerm->level;
                $can[$level] ??= [
                    'switch' => $user->can('manageLevel', [LevelTerm::class, $level]),
                    'reopen' => $user->can('reopen', $levelTerm),
                    'window' => $user->can('manageWindow', $levelTerm),
                ];
                $now = $current->get($level)?->levelTerm;
                $isCurrent = $now?->id === $levelTerm->id;
                $notLater = $now && $term->calendarKey($academicYear) <= $now->term->calendarKey($now->term->academicYear);
                $closed = $levelTerm->status === 'closed';

                $levelTerm->setAttribute('is_current', $isCurrent);
                $levelTerm->setAttribute('can_switch', $can[$level]['switch']);
                $levelTerm->setAttribute('edit_window_open', $levelTerm->isEditWindowOpen());
                $levelTerm->setAttribute('can_reopen', $can[$level]['reopen'] && $closed && $isCurrent);
                $levelTerm->setAttribute('can_window', $can[$level]['window'] && $closed && $notLater);
                // Asked only where it can be true (current term, or an admin), so no query per row.
                $levelTerm->setAttribute('can_set_period', ($isCurrent || $can[$level]['window']) && $user->can('setAssessmentPeriod', $levelTerm));
            }
        }

        return Inertia::render('core/academic-years/show', [
            'academicYear' => $academicYear,
            'canManage' => $user->can('update', $academicYear),
        ]);
    }

    public function store(StoreAcademicYearRequest $request, StoreAcademicYearAction $action): RedirectResponse
    {
        try {
            $year = $action->execute($request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['year' => $e->getMessage()])->withInput();
        }

        return to_route('academic-years.show', $year)->with('message', "{$year->year_label} created.");
    }

    public function update(UpdateAcademicYearRequest $request, AcademicYear $academicYear, UpdateAcademicYearAction $action): RedirectResponse
    {
        try {
            $action->execute($academicYear, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['year' => $e->getMessage()])->withInput();
        }

        return to_route('academic-years.show', $academicYear)->with('message', "{$academicYear->year_label} updated.");
    }

    public function setCurrent(AcademicYear $academicYear, SetCurrentAcademicYearAction $action): RedirectResponse
    {
        $this->authorize('update', $academicYear);

        try {
            $action->execute($academicYear, request()->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['year' => $e->getMessage()]);
        }

        return redirect()->back()
            ->with('message', "{$academicYear->year_label} is now the current academic year.");
    }
}
