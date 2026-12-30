<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Examinations\Actions\SaveWindowAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\SaveWindowRequest;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class WindowController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationWindow::class);
        $sections = $this->sections($request->user());

        return Inertia::render('examinations/windows', [
            'windows' => ExaminationWindow::whereIn('section_id', $sections->pluck('id'))->with(['section:id,name', 'term.academicYear:id,year_label'])
                ->orderByDesc('closes_at')->limit(100)->get()->map(fn (ExaminationWindow $w) => [
                    'id' => $w->id, 'title' => $w->title, 'section' => $w->section->name, 'term' => "{$w->term->name}, {$w->term->academicYear->year_label}",
                    'opens' => $this->local($w->opens_at, 'd M Y H:i'), 'closes' => $this->local($w->closes_at, 'd M Y H:i'),
                    'state' => $w->state(), 'countdown' => $w->countdown(),
                ])->values(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationWindow::class);

        return Inertia::render('examinations/window-form', ['window' => null, 'sections' => $this->sections($request->user())]);
    }

    public function store(SaveWindowRequest $request, SaveWindowAction $action): RedirectResponse
    {
        try {
            $action->execute($request->user(), $request->validated());
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return to_route('exams.windows.index')->with('message', 'Window opened.');
    }

    public function edit(Request $request, ExaminationWindow $window): Response
    {
        $this->authorize('update', $window);

        return Inertia::render('examinations/window-form', [
            'window' => [
                'id' => $window->id, 'title' => $window->title, 'section_id' => $window->section_id, 'status' => $window->status,
                'opens_at' => $this->local($window->opens_at, 'Y-m-d\TH:i'), 'closes_at' => $this->local($window->closes_at, 'Y-m-d\TH:i'),
            ],
            'sections' => $this->sections($request->user()),
        ]);
    }

    public function update(SaveWindowRequest $request, ExaminationWindow $window, SaveWindowAction $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated(), $window);

        return to_route('exams.windows.index')->with('message', 'Window saved.');
    }

    public function close(Request $request, ExaminationWindow $window, SaveWindowAction $action): RedirectResponse
    {
        $action->close($request->user(), $window);

        return back()->with('message', 'Window closed.');
    }

    private function local(Carbon $time, string $format): string
    {
        return $time->copy()->setTimezone(ExaminationWindow::TZ)->format($format);
    }

    /** @return Collection<int, array{id: int, name: string}> */
    private function sections(User $user): Collection
    {
        return Section::orderBy('sort_order')->get()->filter(fn (Section $s) => ExamAccess::leadsSection($user, $s->code))
            ->map(fn (Section $s) => ['id' => $s->id, 'name' => $s->name])->values();
    }
}
