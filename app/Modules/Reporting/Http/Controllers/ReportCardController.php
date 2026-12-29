<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Actions\GenerateReportCardAction;
use App\Modules\Reporting\Http\Requests\GenerateReportCardRequest;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardException;
use App\Modules\Reporting\Support\ClassCardsStatus;
use App\Modules\Reporting\Support\ReportScope;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff preview of ONE card: choose a class, term and pupil, prepare the card, download the PDF. No batch, approval, dispatch or parent access in 4b. */
class ReportCardController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('open', ReportCard::class);
        $user = $request->user();
        $scope = ReportScope::for($user, null);

        $classes = SchoolClass::with('yearGroup.section')->when($scope->classIds() !== null, fn ($q) => $q->whereIn('id', $scope->classIds()))->get()
            ->filter(fn (SchoolClass $c) => $scope->allSubjects($c->id))->sortBy(fn (SchoolClass $c) => $c->yearGroup->section_id.'-'.$c->display_name)->values();
        $terms = Term::with('academicYear')->orderByDesc('id')->get();

        $class = $classes->firstWhere('id', (int) $request->query('class_id'));
        $term = $terms->firstWhere('id', (int) $request->query('term_id'));
        $students = [];
        if ($class !== null && $term !== null) {
            $ids = MarkRoster::classStudentIds($class, (int) $term->academic_year_id);
            $students = Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Student $s) => ['id' => $s->id, 'name' => trim($s->last_name.', '.$s->first_name)])->all();
        }

        $levelTerm = $class !== null && $term !== null ? $this->levelTermForClass($class, $term) : null;
        // The class page rebuilds statuses for every pupil, so it loads after the first paint (the screen shows a skeleton).
        $run = $levelTerm === null ? null : Inertia::defer(fn () => $this->classRun($user, $class, $levelTerm, $students), 'run');

        $card = null;
        $student = $class !== null && $term !== null ? Student::whereIn('id', collect($students)->pluck('id'))->find((int) $request->query('student_id')) : null;
        if ($student !== null) {
            $levelTerm = $this->levelTermFor($student, $term);
            if ($levelTerm !== null) {
                $this->authorize('generate', [ReportCard::class, $student, $levelTerm]);
                $latest = ReportCard::with('template')->where('student_id', $student->id)->where('level_term_id', $levelTerm->id)->orderByDesc('version')->first();
                $card = $latest === null ? null : [
                    'id' => $latest->id, 'version' => $latest->version, 'state' => $latest->render_state, 'provisional' => $latest->provisional,
                    'template' => $latest->template->name, 'printed_on' => Carbon::parse($latest->printed_on)->format('j M Y'),
                    'problem' => $latest->failure_code === null ? null : (CardException::MESSAGES[$latest->failure_code] ?? 'The PDF could not be made.'),
                ];
            }
        }

        return Inertia::render('reports/cards', [
            'classes' => $classes->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->display_name, 'section' => $c->yearGroup->section->name])->all(),
            'terms' => $terms->map(fn (Term $t) => ['id' => $t->id, 'name' => "{$t->academicYear->year_label} - {$t->name}"])->all(),
            'students' => $students,
            'selected' => ['class_id' => $class?->id, 'term_id' => $term?->id, 'student_id' => $student?->id],
            'card' => $card,
            'run' => $run,
        ]);
    }

    public function store(GenerateReportCardRequest $request, GenerateReportCardAction $action): RedirectResponse
    {
        $student = Student::findOrFail($request->validated('student_id'));
        $term = Term::findOrFail($request->validated('term_id'));
        $levelTerm = $this->levelTermFor($student, $term);
        abort_if($levelTerm === null, 403);

        $class = Enrollment::where('student_id', $student->id)->where('academic_year_id', $term->academic_year_id)->orderByDesc('id')->value('class_id');
        $query = ['class_id' => $class, 'term_id' => $term->id, 'student_id' => $student->id];
        try {
            $action->execute($request->user(), $student, $levelTerm);
        } catch (CardException $e) {
            return redirect()->route('reports.cards.index', $query)->withErrors(['card' => $e->getMessage()]);
        }

        return redirect()->route('reports.cards.index', $query)->with('message', 'The card is being prepared.');
    }

    public function pdf(ReportCard $card): StreamedResponse
    {
        $this->authorize('view', $card);
        abort_unless($card->render_state === 'ready' && $card->pdf_path !== null, 404);
        AuditService::log(request()->user(), 'report_card.pdf_downloaded', ReportCard::class, $card->id, null, [
            'student_id' => $card->student_id, 'level_term_id' => $card->level_term_id, 'version' => $card->version,
        ]);

        return Storage::disk(ReportAsset::DISK)->download($card->pdf_path, 'report-card-v'.$card->version.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    private function levelTermForClass(SchoolClass $class, Term $term): ?LevelTerm
    {
        $class->loadMissing('yearGroup.section');

        return LevelTerm::where('term_id', $term->id)->where('level', EntryKinds::level($class->yearGroup->section->code))->first();
    }

    /**
     * The class run panel: term gate, what this user may do, per-pupil state and the latest batch. The reason for opening a term is for admins only.
     *
     * @param  list<array{id: int, name: string}>  $students
     * @return array<string, mixed>
     */
    private function classRun(User $user, SchoolClass $class, LevelTerm $levelTerm, array $students): array
    {
        $section = $class->yearGroup->section;
        $gate = ReportCardTerm::where('level_term_id', $levelTerm->id)->where('section_id', $section->id)->first();
        $canManage = $user->can('openTerm', ReportCard::class);
        $status = app(ClassCardsStatus::class)->for($class, $levelTerm, array_column($students, 'id'));

        return $status + [
            'term_open' => $gate?->mode === 'open',
            'section' => ['id' => $section->id, 'name' => $section->name],
            'can_generate' => $user->can('generateClass', [ReportCard::class, $class, $levelTerm]),
            'can_section' => $user->can('generateSection', [ReportCard::class, $section, $levelTerm]),
            'can_approve' => $user->can('approveClass', [ReportCard::class, $class, $levelTerm]),
            'can_approve_section' => $user->can('approveSection', [ReportCard::class, $section, $levelTerm]),
            'can_manage_term' => $canManage,
            'term_reason' => $canManage ? $gate?->reason : null,
        ];
    }

    private function levelTermFor(Student $student, Term $term): ?LevelTerm
    {
        $code = Enrollment::with('schoolClass.yearGroup.section')->where('student_id', $student->id)->where('academic_year_id', $term->academic_year_id)
            ->orderByDesc('id')->first()?->schoolClass->yearGroup->section->code;

        return $code === null ? null : LevelTerm::where('term_id', $term->id)->where('level', EntryKinds::level($code))->first();
    }
}
