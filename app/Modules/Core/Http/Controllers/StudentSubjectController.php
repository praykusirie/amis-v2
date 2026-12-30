<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\AssignStudentSubjectAction;
use App\Modules\Core\Actions\AssignStudentSubjectBulkAction;
use App\Modules\Core\Actions\RemoveStudentSubjectAction;
use App\Modules\Core\Http\Requests\AssignStudentSubjectRequest;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentSubjectController extends Controller
{
    use AuthorizesRequests;

    /** Overview: list accessible classes for picking one to manage optional subject enrolments. */
    public function overview(Request $request): Response
    {
        $this->authorize('viewAny', StudentSubject::class);

        $user = $request->user();
        // Enrolments this academic year, counted in the same query as the list; with no current year every class shows 0.
        $currentYearId = AcademicYear::where('is_current', true)->value('id');
        $query = SchoolClass::with('yearGroup.section')
            ->withCount(['studentSubjects' => fn ($q) => $q->where('academic_year_id', $currentYearId)])
            ->orderBy('year_group_id')
            ->inSection($request->integer('section_id'));

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
            $query->whereIn('year_group_id', $yearGroupIds);
        }

        return Inertia::render('teaching/student-subjects/overview', [
            'sections' => Section::visibleTo($user)->orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['section_id' => $request->integer('section_id') ?: null],
            'classes' => $query->get(),
            'canAssign' => $user->can('students.subject_assign'),
        ]);
    }

    public function index(Request $request, SchoolClass $schoolClass): Response
    {
        $this->authorize('viewClass', [StudentSubject::class, $schoolClass]);

        $yearId = $request->get('academic_year_id');
        $currentYear = AcademicYear::where('is_current', true)->first();
        $effectiveYearId = $yearId ?? $currentYear?->id;

        $enrolledStudentIds = $effectiveYearId
            ? Enrollment::where('class_id', $schoolClass->id)
                ->where('academic_year_id', $effectiveYearId)
                ->where('status', 'active')
                ->pluck('student_id')
            : collect();

        $optionalSubjects = Subject::where('is_optional', true)
            ->where('is_active', true)
            ->whereHas('section', fn ($q) => $q->whereIn('id', function ($sub) use ($schoolClass) {
                $sub->select('sections.id')
                    ->from('sections')
                    ->join('year_groups', 'year_groups.section_id', '=', 'sections.id')
                    ->where('year_groups.id', $schoolClass->year_group_id);
            }))
            ->get(['id', 'name', 'code']);

        $assignments = $effectiveYearId
            ? StudentSubject::with(['student', 'subject'])
                ->where('class_id', $schoolClass->id)
                ->where('academic_year_id', $effectiveYearId)
                ->get()
            : collect();

        return Inertia::render('teaching/student-subjects/index', [
            'schoolClass' => $schoolClass->load('yearGroup.section'),
            'students' => Student::whereIn('id', $enrolledStudentIds)->orderBy('last_name')->get(['id', 'first_name', 'last_name']),
            'optionalSubjects' => $optionalSubjects,
            'assignments' => $assignments,
            'academicYears' => AcademicYear::orderByDesc('start_date')->get(['id', 'year_label']),
            'filters' => ['academic_year_id' => $effectiveYearId],
            'canAssign' => request()->user()->can('students.subject_assign'),
        ]);
    }

    public function store(
        AssignStudentSubjectRequest $request,
        SchoolClass $schoolClass,
        AssignStudentSubjectAction $action,
        AssignStudentSubjectBulkAction $bulk,
    ): RedirectResponse {
        $data = $request->validated();
        $student = Student::findOrFail($data['student_id']);
        $academicYear = AcademicYear::findOrFail($data['academic_year_id']);

        if (! empty($data['subject_ids'])) {
            try {
                $result = $bulk->execute($request->user(), $student, $schoolClass, $academicYear, $data['subject_ids']);
            } catch (\InvalidArgumentException $e) {
                return redirect()->back()->withErrors(['assignment' => $e->getMessage()]);
            }

            return redirect()->back()->with('message', "{$result['created']} added, {$result['existed']} already existed.");
        }

        $subject = Subject::findOrFail($data['subject_id']);

        try {
            $action->execute($request->user(), $student, $subject, $schoolClass, $academicYear);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['assignment' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', 'Student enrolled in subject.');
    }

    public function destroy(
        SchoolClass $schoolClass,
        StudentSubject $studentSubject,
        RemoveStudentSubjectAction $action,
    ): RedirectResponse {
        try {
            $action->execute(request()->user(), $studentSubject);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['assignment' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', 'Student removed from subject.');
    }
}
