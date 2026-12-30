<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessment\Support\StudentLatestResults;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\StudentTermAttendance;
use App\Modules\Core\Actions\MoveStudentAction;
use App\Modules\Core\Actions\StoreStudentAction;
use App\Modules\Core\Actions\UpdateStudentAction;
use App\Modules\Core\Http\Requests\MoveStudentRequest;
use App\Modules\Core\Http\Requests\StoreStudentRequest;
use App\Modules\Core\Http\Requests\UpdateStudentRequest;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SavedView;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Imports\Models\Import;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Student::class);

        $user = $request->user();
        $filters = array_filter(
            $request->only(['search', 'class_id', 'section_id', 'status']),
            fn ($value) => is_string($value) && trim($value) !== '',
        );

        $query = Student::with(['activeEnrollment.schoolClass.yearGroup.section'])
            ->visibleTo($user)
            ->select('students.*');

        if (isset($filters['search'])) {
            $term = '%'.trim($filters['search']).'%';
            $query->where(function ($q) use ($term) {
                $q->where('students.first_name', 'like', $term)
                    ->orWhere('students.last_name', 'like', $term)
                    ->orWhere('students.admission_number', 'like', $term);
            });
        }

        if (isset($filters['class_id'])) {
            $query->whereHas('activeEnrollment', fn ($q) => $q->where('class_id', $filters['class_id']));
        }

        if (isset($filters['section_id'])) {
            $classIds = SchoolClass::whereHas('yearGroup', fn ($q) => $q->where('section_id', $filters['section_id']))->pluck('id');
            $query->whereHas('activeEnrollment', fn ($q) => $q->whereIn('class_id', $classIds));
        }

        // Quick-chip counts cover the search, section and class scope but ignore the status filter itself.
        $activeCount = (clone $query)->where('students.status', 'active')->count();
        $leftCount = (clone $query)->where('students.status', 'left')->count();
        $counts = ['all' => $activeCount + $leftCount, 'active' => $activeCount, 'left' => $leftCount];

        if (isset($filters['status'])) {
            $query->where('students.status', $filters['status']);
        }

        // Whitelisted sort; anything else falls back to name and is dropped from the echoed filters.
        $sort = (string) $request->query('sort', 'name');
        $sort = in_array($sort, ['name', 'class', 'admitted'], true) ? $sort : 'name';
        $direction = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        if ($request->query('sort') === $sort) {
            $filters['sort'] = $sort;
            if ($request->query('dir') === $direction) {
                $filters['dir'] = $direction;
            }
        }

        if ($sort === 'name') {
            $query->orderBy('students.last_name', $direction)->orderBy('students.first_name', $direction);
        } else {
            // The active-enrolment condition lives in the join, so students without one are kept (left join).
            $query->leftJoin('student_enrollments as active_enrollment', function ($join) {
                $join->on('active_enrollment.student_id', '=', 'students.id')
                    ->where('active_enrollment.status', '=', 'active');
            });

            if ($sort === 'class') {
                $query->leftJoin('classes as sort_class', 'sort_class.id', '=', 'active_enrollment.class_id')
                    ->leftJoin('year_groups as sort_year_group', 'sort_year_group.id', '=', 'sort_class.year_group_id')
                    ->orderBy('sort_year_group.sort_order', $direction)
                    ->orderBy('sort_class.stream', $direction);
            } else {
                $query->orderBy('active_enrollment.starts_on', $direction);
            }

            $query->orderBy('students.last_name')->orderBy('students.first_name');
        }

        $students = $query->orderBy('students.id')->paginate(30)->withQueryString();

        $sections = Section::orderBy('sort_order')->get(['id', 'name', 'code']);

        $accessibleClassIds = $this->accessibleClassIds($user);
        $classes = SchoolClass::with('yearGroup.section')
            ->whereIn('id', $accessibleClassIds)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'display_name' => $c->display_name]);

        return Inertia::render('students/index', [
            'students' => $students,
            'sections' => $sections,
            'classes' => $classes,
            'filters' => $filters,
            'counts' => $counts,
            'canAdd' => $user->can('students.add'),
            'canEdit' => $user->can('students.edit'),
            'canImport' => $user->can('create', Import::class),
            'savedViews' => SavedView::where('user_id', $user->id)->where('page', 'students')->orderBy('name')->get(['id', 'name', 'filters']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Student::class);

        $user = request()->user();
        $classIds = $this->accessibleClassIds($user);

        $classes = SchoolClass::with('yearGroup.section')
            ->whereIn('id', $classIds)
            ->where('is_active', true)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'display_name' => $c->display_name]);

        $currentYear = AcademicYear::where('is_current', true)->first();

        return Inertia::render('students/create', [
            'classes' => $classes,
            'currentYear' => $currentYear,
        ]);
    }

    public function store(StoreStudentRequest $request, StoreStudentAction $action): RedirectResponse
    {
        try {
            $student = $action->execute($request->validated(), $request->user());
        } catch (UniqueConstraintViolationException) {
            return redirect()->back()->withErrors(['admission_number' => 'This admission number is already taken.'])->withInput();
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['student' => $e->getMessage()])->withInput();
        }

        return to_route('students.show', $student)->with('message', 'Student added.');
    }

    public function show(Student $student): Response
    {
        $this->authorize('view', $student);

        $student->load([
            'enrollments.schoolClass.yearGroup.section',
            'enrollments.academicYear',
            'leaveRequests.requester',
            'leaveRequests.reviewer',
            'guardians',
        ]);

        $siblings = $student->siblings()
            ->with('activeEnrollment.schoolClass.yearGroup.section')
            ->get();

        $user = request()->user();

        // The review note is for people who review leave; everyone else sees status and reviewer only.
        $canReviewLeave = $user->can('students.leave.approve');
        if (! $canReviewLeave) {
            $student->leaveRequests->each->makeHidden('review_note');
        }

        return Inertia::render('students/show', [
            'student' => array_merge($student->toArray(), ['siblings' => $siblings]),
            'canEdit' => $user->can('update', $student),
            'canSubmitLeave' => $user->can('submitLeaveRequest', $student),
            'canManageGuardians' => $user->can('guardians.manage'),
            'canReviewLeave' => $canReviewLeave,
            'subjectsCard' => $this->subjectsCard($student, $user),
            'attendanceCard' => $user->can('viewHistory', [DailyAttendance::class, $student])
                ? app(StudentTermAttendance::class)->summary($user, $student)
                : null,
            'resultsCard' => app(StudentLatestResults::class)->for($user, $student),
            'guardianMatch' => fn () => session('guardian_match'),
        ]);
    }

    /**
     * Read-only "which subjects does this student take" card for the current year.
     * Stage decides: only IGCSE and A-Level students elect subjects; everyone else takes the class's subjects.
     *
     * @return array<string, mixed>|null
     */
    private function subjectsCard(Student $student, User $user): ?array
    {
        $year = AcademicYear::where('is_current', true)->first();
        $class = $year
            ? $student->enrollments->first(fn ($e) => $e->status === 'active' && $e->academic_year_id === $year->id)?->schoolClass
            : null;

        if (! $class) {
            return null;
        }

        $elective = in_array($class->yearGroup?->section?->code, ['igcse', 'a_level'], true);
        $subjects = [];

        if ($elective) {
            $subjects = StudentSubject::with(['subject:id,name', 'schoolClass.yearGroup', 'assignedBy:id,name'])
                ->where('student_id', $student->id)
                ->where('academic_year_id', $year->id)
                ->get()
                ->sortBy(fn ($row) => $row->subject?->name)
                ->map(fn ($row) => [
                    'id' => $row->id,
                    'subject' => $row->subject?->name,
                    'class' => $row->schoolClass?->display_name,
                    'assigned_by' => $row->assignedBy?->name,
                    'assigned_at' => $row->assigned_at?->toDateString(),
                ])->values()->all();
        }

        return [
            'mode' => $elective ? 'elected' : 'all',
            'class' => $class->display_name,
            'subjects' => $subjects,
            // Same rules as the class page itself, so the link never leads to a 403.
            'assign_url' => $elective && $user->can('create', StudentSubject::class) && $user->can('viewClass', [StudentSubject::class, $class])
                ? route('student-subjects.show', $class)
                : null,
        ];
    }

    public function edit(Student $student): Response
    {
        $this->authorize('update', $student);

        $user = request()->user();
        $classIds = $this->accessibleClassIds($user);

        $classes = SchoolClass::with('yearGroup.section')
            ->whereIn('id', $classIds)
            ->where('is_active', true)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'display_name' => $c->display_name]);

        $student->load('activeEnrollment.schoolClass.yearGroup.section');

        return Inertia::render('students/edit', [
            'student' => $student,
            'classes' => $classes,
        ]);
    }

    public function update(UpdateStudentRequest $request, Student $student, UpdateStudentAction $action): RedirectResponse
    {
        try {
            $action->execute($student, $request->validated(), $request->user());
        } catch (UniqueConstraintViolationException) {
            return redirect()->back()->withErrors(['admission_number' => 'This admission number is already taken.']);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['student' => $e->getMessage()])->withInput();
        }

        return to_route('students.show', $student)->with('message', 'Student updated.');
    }

    public function move(MoveStudentRequest $request, Student $student, MoveStudentAction $action): RedirectResponse
    {
        try {
            $action->execute($student, (int) $request->validated('class_id'), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['class_id' => $e->getMessage()]);
        }

        return to_route('students.show', $student)->with('message', 'Student moved to new class.');
    }

    /** @return Collection<int, int> */
    private function accessibleClassIds(User $user): Collection
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return SchoolClass::pluck('id');
        }

        $sectionIds = $user->scopedSections()->pluck('sections.id');
        $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');

        return SchoolClass::whereIn('year_group_id', $yearGroupIds)->pluck('id');
    }
}
