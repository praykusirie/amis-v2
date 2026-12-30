<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\AttendanceAlerts;
use App\Modules\Attendance\Support\AttendanceSnapshot;
use App\Modules\Attendance\Support\DashboardPage;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Support\ReportScope;
use Illuminate\Support\Collection;

/**
 * The home page of an administrator, a head or a deputy. Every number comes from the code of the page it links to, for the same person:
 * the attendance dashboard (AttendanceAccess, AttendanceSnapshot, AttendanceAlerts, DashboardPage), the Students list (Student::visibleTo),
 * withdrawal requests (StudentLeaveRequest::visibleTo) and the report card approval rule (ReportScope). No grid is built, so the cost does not
 * grow with pupils. A number that does not exist (no term, no register, no permission) is null and shows as a dash, never as zero.
 */
final class LeadersDashboard
{
    private const ADMINS = ['super_admin', 'admin'];

    public function __construct(
        private readonly AttendanceSnapshot $snapshot,
        private readonly AttendanceAlerts $alerts,
        private readonly DashboardPage $attendance,
    ) {}

    public static function applies(User $user): bool
    {
        return $user->is_active && LinkedClasses::isLeader($user);
    }

    /**
     * @return array{
     *     scope: string,
     *     cards: array{
     *         present: array{pct: int|null, present: int, students: int, not_recorded: int, state: string, message: string|null}|null,
     *         unrecorded: int|null,
     *         cards_waiting: int|null,
     *         withdrawals: int|null,
     *     },
     *     sections: list<array{code: string, name: string, students: int}>,
     *     week: list<array{date: string, pct: int|null}>,
     *     todo: list<array{key: string, label: string, hint: string, href: string, action: string}>,
     *     actions: list<array{key: string, label: string, href: string}>,
     *     roles: list<string>
     * }
     */
    public function for(User $user): array
    {
        $yearId = (int) AcademicYear::where('is_current', true)->value('id');
        $today = SchoolCalendar::today();
        $classes = $user->can('attendance.daily.view') ? (new AttendanceAccess($user))->classes() : collect();

        $present = null;
        $unrecorded = null;
        $week = [];
        if ($classes->isNotEmpty()) {
            $day = $this->snapshot->day($classes, $today);
            $t = $day['totals'];
            $ready = $day['state'] === 'ready';
            $present = [
                'pct' => $ready ? $t['pct_present'] : null,
                'present' => $ready ? (int) $t['present'] : 0,
                'students' => $ready ? (int) $t['students'] : 0,
                'not_recorded' => $ready ? (int) $t['not_recorded'] : 0,
                'state' => $day['state'],
                'message' => $day['message'],
            ];
            $unrecorded = $this->alerts->unrecorded($classes)['total'];
            foreach ($this->attendance->snapshot($user, 'week', $today)['rows'] as $row) {
                $week[] = ['date' => (string) $row['date'], 'pct' => $row['pct_present'] === null ? null : (int) $row['pct_present']];
            }
        }

        $waiting = $this->cardsWaiting($user, $yearId);
        $withdrawals = $user->can('viewAny', StudentLeaveRequest::class)
            ? StudentLeaveRequest::query()->visibleTo($user)->where('status', 'pending')->count()
            : null;
        $homeroom = $user->hasRole(self::ADMINS) ? $this->homeroomWithoutSubject($yearId) : null;

        return [
            'scope' => $this->scopeLabel($user),
            'cards' => ['present' => $present, 'unrecorded' => $unrecorded, 'cards_waiting' => $waiting, 'withdrawals' => $withdrawals],
            'sections' => $this->studentsBySection($user),
            'week' => $week,
            'todo' => $this->todo($unrecorded, $waiting, $withdrawals, $homeroom),
            'actions' => $this->actions($user, $classes->isNotEmpty(), $waiting !== null, $withdrawals !== null),
            'roles' => $user->getRoleNames()->map(fn ($r) => ucwords(str_replace('_', ' ', (string) $r)))->values()->all(),
        ];
    }

    private function scopeLabel(User $user): string
    {
        if ($user->hasRole(self::ADMINS)) {
            return 'Whole school';
        }

        return $user->scopedSections()->orderBy('sort_order')->pluck('name')->implode(', ');
    }

    /**
     * Active pupils per section, counted through the same Student::visibleTo scope as the Students list.
     *
     * @return list<array{code: string, name: string, students: int}>
     */
    private function studentsBySection(User $user): array
    {
        $sections = $user->hasRole(self::ADMINS) ? Section::query() : $user->scopedSections();
        $sections = $sections->orderBy('sort_order')->get(['sections.id', 'sections.code', 'sections.name']);
        $counts = Student::visibleTo($user)->where('students.status', 'active')
            ->join('student_enrollments as e', fn ($j) => $j->on('e.student_id', '=', 'students.id')->where('e.status', '=', 'active'))
            ->join('classes as c', 'c.id', '=', 'e.class_id')
            ->join('year_groups as y', 'y.id', '=', 'c.year_group_id')
            ->groupBy('y.section_id')->selectRaw('y.section_id, count(distinct students.id) as n')->pluck('n', 'section_id');

        return $sections->map(fn (Section $s) => ['code' => $s->code, 'name' => $s->name, 'students' => (int) ($counts[$s->id] ?? 0)])->values()->all();
    }

    /**
     * Pupils whose newest report card is ready and not yet approved (or needs approving again), in the classes this person may approve. The rule
     * is the policy's: reports.approve, a leader, the whole class in scope. Null when the person may not approve at all.
     */
    private function cardsWaiting(User $user, int $yearId): ?int
    {
        if (! $user->can('reports.approve') || ! $user->can('reports.generate')) {
            return null;
        }
        $scope = ReportScope::for($user, $yearId);
        if (! $scope->leader) {
            return null;
        }
        $terms = CurrentLevelTerm::pluck('level_term_id', 'level');
        $classes = SchoolClass::with('yearGroup.section')->where('is_active', true)
            ->when($scope->classIds() !== null, fn ($q) => $q->whereIn('id', $scope->classIds()))->get()
            ->filter(fn (SchoolClass $c) => $scope->allSubjects($c->id));

        $total = 0;
        foreach ($classes->groupBy(fn (SchoolClass $c) => EntryKinds::level($c->yearGroup->section->code)) as $level => $group) {
            $termId = $terms->get($level);
            if ($termId === null) {
                continue;
            }
            $studentIds = $group->flatMap(fn (SchoolClass $c) => MarkRoster::classStudentIds($c, $yearId))->unique()->values()->all();
            if ($studentIds === []) {
                continue;
            }
            $cards = ReportCard::select(['student_id', 'version', 'status', 'stale_at', 'render_state', 'provisional'])
                ->where('level_term_id', $termId)->whereIn('student_id', $studentIds)->orderByDesc('version')->get();
            $total += $this->waiting($cards);
        }

        return $total;
    }

    /** @param  Collection<int, ReportCard>  $cards  newest version first */
    private function waiting(Collection $cards): int
    {
        $count = 0;
        foreach ($cards->unique('student_id') as $card) {
            if ($card->render_state !== 'ready' || $card->provisional) {
                continue;
            }
            $stale = in_array($card->status, ReportCard::LOCKING, true) && $card->stale_at !== null;
            if ($card->status === 'draft' || $stale) {
                $count++;
            }
        }

        return $count;
    }

    /** Secondary homeroom teachers with no subject assigned this year: a count only, as in `readiness:homeroom-without-assignments`. */
    private function homeroomWithoutSubject(int $yearId): int
    {
        $assigned = TeacherAssignment::where('academic_year_id', $yearId)->distinct()->pluck('user_id')->flip();

        return ClassStaff::where('role', 'homeroom')->with('schoolClass.yearGroup.section')->get()
            ->filter(fn (ClassStaff $s) => $s->schoolClass !== null && $s->schoolClass->is_active
                && EntryKinds::level($s->schoolClass->yearGroup->section->code) === 'secondary'
                && in_array('numeric', EntryKinds::for($s->schoolClass->yearGroup->section->code), true))
            ->pluck('user_id')->unique()->reject(fn (int $id) => $assigned->has($id))->count();
    }

    /** @return list<array{key: string, label: string, hint: string, href: string, action: string}> */
    private function todo(?int $unrecorded, ?int $waiting, ?int $withdrawals, ?int $homeroom): array
    {
        $todo = [];
        if ($unrecorded) {
            $todo[] = ['key' => 'unrecorded', 'label' => $unrecorded.' '.($unrecorded === 1 ? 'class has' : 'classes have').' no attendance recorded', 'hint' => 'On a school day this term.', 'href' => '/attendance/dashboard', 'action' => 'See the alerts'];
        }
        if ($waiting) {
            $todo[] = ['key' => 'cards', 'label' => $waiting.' report '.($waiting === 1 ? 'card' : 'cards').' waiting for approval', 'hint' => 'Ready and not yet approved.', 'href' => '/reports/cards', 'action' => 'Open report cards'];
        }
        if ($withdrawals) {
            $todo[] = ['key' => 'withdrawals', 'label' => $withdrawals.' withdrawal '.($withdrawals === 1 ? 'request' : 'requests').' to decide', 'hint' => 'Waiting for a decision.', 'href' => '/students/leave-requests', 'action' => 'Open requests'];
        }
        if ($homeroom) {
            $todo[] = ['key' => 'homeroom', 'label' => $homeroom.' secondary homeroom '.($homeroom === 1 ? 'teacher has' : 'teachers have').' no subject assigned', 'hint' => 'They can view marks but not enter them.', 'href' => '/teacher-assignments', 'action' => 'Open assignments'];
        }

        return $todo;
    }

    /** @return list<array{key: string, label: string, href: string}> */
    private function actions(User $user, bool $attendance, bool $cards, bool $withdrawals): array
    {
        $out = [];
        if ($attendance) {
            $out[] = ['key' => 'attendance', 'label' => 'Attendance dashboard', 'href' => '/attendance/dashboard'];
        }
        if ($cards) {
            $out[] = ['key' => 'cards', 'label' => 'Report cards', 'href' => '/reports/cards'];
        }
        if ($user->can('students.view')) {
            $out[] = ['key' => 'students', 'label' => 'Students', 'href' => '/students'];
        }
        if ($withdrawals) {
            $out[] = ['key' => 'withdrawals', 'label' => 'Withdrawal requests', 'href' => '/students/leave-requests'];
        }

        return $out;
    }
}
