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
        $currentIds = CurrentLevelTerm::pluck('level_term_id')->all();
        $canSwitch = [];
        foreach ($academicYear->terms as $term) {
            foreach ($term->levelTerms as $levelTerm) {
                $canSwitch[$levelTerm->level] ??= $user->can('manageLevel', [LevelTerm::class, $levelTerm->level]);
                $levelTerm->setAttribute('is_current', in_array($levelTerm->id, $currentIds, true));
                $levelTerm->setAttribute('can_switch', $canSwitch[$levelTerm->level]);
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
