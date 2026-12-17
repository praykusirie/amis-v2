<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessment\Actions\StoreSchemeAction;
use App\Modules\Assessment\Actions\StoreSchemeVersionAction;
use App\Modules\Assessment\Http\Requests\StoreSchemeRequest;
use App\Modules\Assessment\Http\Requests\StoreSchemeVersionRequest;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Support\VisibleSections;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchemeController extends Controller
{
    use AuthorizesRequests;

    /** @var list<string> */
    private const VERSION_DETAIL = ['versions.components', 'versions.reportSubjects.subject', 'versions.gradeScale', 'versions.ratingScale'];

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AssessmentScheme::class);
        $sections = VisibleSections::for($request->user());

        $schemes = AssessmentScheme::with(self::VERSION_DETAIL)
            ->whereIn('section_id', $sections->pluck('id'))
            ->orderBy('section_id')->orderBy('name')
            ->get();
        $usedBy = YearGroupSchemeDefault::with('yearGroup')->whereIn('assessment_scheme_id', $schemes->modelKeys())->get()
            ->sortBy('yearGroup.sort_order')->groupBy('assessment_scheme_id');
        foreach ($schemes as $scheme) {
            $scheme->setAttribute('used_by', $usedBy->get($scheme->id)?->pluck('yearGroup.name')->unique()->values()->all() ?? []);
        }

        return Inertia::render('assessment/schemes/index', [
            'schemes' => $schemes,
            'sections' => $sections,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', AssessmentScheme::class);

        return $this->form($request->user(), null);
    }

    public function createVersion(Request $request, AssessmentScheme $scheme): Response
    {
        $this->authorize('update', $scheme);

        return $this->form($request->user(), $scheme->load(self::VERSION_DETAIL));
    }

    public function store(StoreSchemeRequest $request, StoreSchemeAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return to_route('assessment.schemes.index')->with('message', 'Scheme created.');
    }

    public function storeVersion(StoreSchemeVersionRequest $request, AssessmentScheme $scheme, StoreSchemeVersionAction $action): RedirectResponse
    {
        $action->execute($scheme, $request->validated(), $request->user());

        return to_route('assessment.schemes.index')->with('message', 'New scheme version saved.');
    }

    private function form(User $user, ?AssessmentScheme $scheme): Response
    {
        $sections = VisibleSections::for($user);
        $ids = $sections->pluck('id');

        return Inertia::render('assessment/schemes/form', [
            'scheme' => $scheme,
            'sections' => $sections,
            'gradeScales' => GradeScale::whereIn('section_id', $ids)->orderBy('name')->orderByDesc('version')->get(),
            'ratingScales' => RatingScale::whereIn('section_id', $ids)->orderBy('name')->orderByDesc('version')->get(),
            'subjects' => Subject::whereIn('section_id', $ids)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'section_id']),
        ]);
    }
}
