<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Actions\AssignTeacherAction;
use App\Modules\Core\Actions\AssignTeacherBulkAction;
use App\Modules\Core\Actions\RemoveTeacherAssignmentAction;
use App\Modules\Core\Http\Requests\AssignTeacherBulkRequest;
use App\Modules\Core\Http\Requests\AssignTeacherRequest;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeacherAssignmentController extends Controller
{
    use AuthorizesRequests;

    /** Overview: list all accessible classes for picking one to manage. */
    public function overview(Request $request): Response
    {
        $this->authorize('viewAny', TeacherAssignment::class);

        $user = $request->user();
        // The count is for the current academic year, in one query for the whole list; with no current year every class shows 0.
        $currentYearId = AcademicYear::where('is_current', true)->value('id');
        $query = SchoolClass::with('yearGroup.section')
            ->withCount(['teacherAssignments' => fn ($q) => $q->where('academic_year_id', $currentYearId)])
            ->orderBy('year_group_id')
            ->inSection($request->integer('section_id'));

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
            $query->whereIn('year_group_id', $yearGroupIds);
        }

        $classes = $query->get();
        $canManage = $user->can('teaching_load.manage');

        return Inertia::render('teaching/teacher-assignments/overview', [
            'sections' => Section::visibleTo($user)->orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['section_id' => $request->integer('section_id') ?: null],
            'classes' => $classes,
            'canManage' => $canManage,
            'canImport' => $user->can('create', [Import::class, 'teaching_load']),
            'assignByTeacher' => $canManage ? $this->assignByTeacherData($user) : null,
        ]);
    }

    /**
     * What the "Assign by teacher" pop-up needs: every active staff account (a teacher may teach on both sides, so this is not
     * narrowed to the actor's sections), the subjects the actor may use, and the pairs that already exist this year so they show as skipped.
     *
     * @return array<string, mixed>
     */
    private function assignByTeacherData(User $user): array
    {
        // Every class the actor may see, whatever section filter the overview is showing, so one save can span both sides.
        $classQuery = SchoolClass::with('yearGroup.section')->orderBy('year_group_id');
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $classQuery->whereIn('year_group_id', YearGroup::whereIn('section_id', $user->scopedSections()->pluck('sections.id'))->pluck('id'));
        }
        $classes = $classQuery->get();

        $currentYear = AcademicYear::where('is_current', true)->first(['id', 'year_label']);

        $subjectQuery = Subject::where('is_active', true)->orderBy('name');
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $subjectQuery->whereIn('section_id', $user->scopedSections()->pluck('sections.id'));
        }

        return [
            'classes' => $classes,
            'academicYear' => $currentYear,
            'teachers' => User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['parent']))
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
            'subjects' => $subjectQuery->get(['id', 'name', 'section_id']),
            'existing' => $currentYear
                ? TeacherAssignment::where('academic_year_id', $currentYear->id)
                    ->whereIn('class_id', $classes->pluck('id'))
                    ->get(['user_id', 'class_id', 'subject_id'])
                    ->map(fn (TeacherAssignment $a) => [$a->user_id, $a->class_id, $a->subject_id])
                    ->values()
                : [],
        ];
    }

    public function index(Request $request, SchoolClass $schoolClass): Response
    {
        $this->authorize('viewClass', [TeacherAssignment::class, $schoolClass]);

        $yearId = $request->get('academic_year_id');
        $query = TeacherAssignment::with(['user' => fn ($q) => $q->withHasPhoto(), 'subject', 'academicYear'])
            ->where('class_id', $schoolClass->id);

        if ($yearId) {
            $query->where('academic_year_id', (int) $yearId);
        }

        $user = $request->user();
        $subjectQuery = Subject::where('is_active', true)->orderBy('name');
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $subjectQuery->whereIn('section_id', $sectionIds);
        }

        return Inertia::render('teaching/teacher-assignments/index', [
            'schoolClass' => $schoolClass->load('yearGroup.section'),
            'assignments' => $query->get(),
            'teachers' => User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['parent']))
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
            'subjects' => $subjectQuery->get(['id', 'name', 'code', 'section_id']),
            'academicYears' => AcademicYear::orderByDesc('start_date')->get(['id', 'year_label']),
            'filters' => ['academic_year_id' => $yearId],
            'canManage' => $user->can('teaching_load.manage'),
        ]);
    }

    public function store(
        AssignTeacherRequest $request,
        SchoolClass $schoolClass,
        AssignTeacherAction $action,
    ): RedirectResponse {
        $data = $request->validated();
        $teacher = User::findOrFail($data['user_id']);
        $subject = Subject::findOrFail($data['subject_id']);
        $academicYear = AcademicYear::findOrFail($data['academic_year_id']);

        try {
            $action->execute($request->user(), $teacher, $schoolClass, $subject, $academicYear);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['assignment' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', 'Teacher assigned.');
    }

    /** One teacher, many class and subject pairs in one save; see AssignTeacherBulkAction for the rules. */
    public function storeBulk(AssignTeacherBulkRequest $request, AssignTeacherBulkAction $action): RedirectResponse
    {
        $data = $request->validated();

        try {
            $result = $action->execute(
                $request->user(),
                User::findOrFail($data['user_id']),
                AcademicYear::findOrFail($data['academic_year_id']),
                $data['pairs'],
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['assignment' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', "{$result['created']} added, {$result['existed']} already existed.");
    }

    public function destroy(
        SchoolClass $schoolClass,
        TeacherAssignment $teacherAssignment,
        RemoveTeacherAssignmentAction $action,
    ): RedirectResponse {
        try {
            $action->execute(request()->user(), $teacherAssignment);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['assignment' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', 'Assignment removed.');
    }
}
