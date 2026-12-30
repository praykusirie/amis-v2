<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Assessment\Support\CommentGrid;
use App\Modules\Assessment\Support\CpaGrid;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkGrid;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Assessment\Support\SkillGrid;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\AttendanceSnapshot;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\TeacherAssignment;
use Illuminate\Support\Collection;

/**
 * What a teacher has left to do, for the dashboard. Nothing here decides who may enter anything: every count comes from the
 * same grid the teacher opens (MarkGrid, CpaGrid, SkillGrid, CommentGrid), asked for the same class and subject, so the dashboard
 * can never show a class or subject the grid refuses and its numbers equal the grid's own filled and expected cells.
 */
final class TeacherDashboard
{
    /** Roles that get this dashboard. Leaders (heads, deputies, admins) keep the school-wide cards. */
    public const ROLES = ['subject_teacher', 'homeroom_teacher', 'assistant_teacher'];

    public function __construct(
        private MarkGrid $marks,
        private CpaGrid $cpa,
        private SkillGrid $skills,
        private CommentGrid $comments,
        private AttendanceSnapshot $snapshot,
    ) {}

    public static function applies(User $user): bool
    {
        return $user->is_active && ! LinkedClasses::isLeader($user) && $user->hasRole(self::ROLES);
    }

    /**
     * @return array{
     *     classes: list<array<string, mixed>>,
     *     totals: array<string, int|null>,
     *     todo: list<array{key: string, label: string, hint: string, href: string, action: string}>,
     *     progress: array{entered: int, expected: int}|null,
     *     actions: list<array{key: string, label: string, href: string}>,
     *     roles: list<string>
     * }
     */
    public function for(User $user): array
    {
        $yearId = (int) AcademicYear::where('is_current', true)->value('id');
        $ids = LinkedClasses::ids($user);
        $classes = SchoolClass::with('yearGroup.section')->whereIn('id', $ids)->where('is_active', true)->get()
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->section->sort_order, $c->yearGroup->sort_order, $c->stream])->values();
        $staff = ClassStaff::where('user_id', $user->id)->whereIn('class_id', $classes->pluck('id'))->get()->keyBy('class_id');
        $assigned = TeacherAssignment::with('subject')->where('user_id', $user->id)->where('academic_year_id', $yearId)
            ->whereIn('class_id', $classes->pluck('id'))->get()->groupBy('class_id');

        [$registers, $canRecord] = $this->registers($user, $classes->filter(fn (SchoolClass $c) => $staff->has($c->id))->values());
        $commentClasses = collect($this->comments->build($user, false, null, null)['classes'])->pluck('id')->all();
        $commentSubjects = collect($this->comments->build($user, true, null, null)['classes'])->keyBy('id');

        $rows = [];
        $todo = [];
        $totals = ['registers' => 0, 'marks' => 0, 'ratings' => 0, 'comments' => 0, 'students' => 0];
        $entered = 0;
        $expected = 0;
        $seen = [];
        $ratingKinds = [];
        $commentKinds = [];

        foreach ($classes as $class) {
            $code = $class->yearGroup->section->code;
            $level = EntryKinds::level($code);
            $kinds = EntryKinds::for($code);
            $termId = (int) CurrentLevelTerm::where('level', $level)->value('level_term_id');
            $students = MarkRoster::classStudentIds($class, $yearId);
            foreach ($students as $id) {
                $seen[$id] = true;
            }
            $name = $class->display_name;
            $row = ['id' => $class->id, 'name' => $name, 'section' => $class->yearGroup->section->name, 'students' => count($students),
                'roles' => [], 'register' => null, 'marks' => null, 'ratings' => null, 'comments' => null];
            if ($member = $staff->get($class->id)) {
                $row['roles'][] = $member->role === 'assistant' ? 'Assistant' : 'Homeroom';
            }

            $register = $registers[$class->id] ?? null;
            if ($register !== null) {
                $row['register'] = $register;
                if ($register === 'to_record') {
                    $totals['registers']++;
                    $todo[] = ['key' => "register-{$class->id}", 'label' => "Record attendance for {$name}", 'hint' => 'The register is not saved yet today.', 'href' => '/attendance/register', 'action' => 'Open register'];
                }
            }

            $subjects = ($assigned->get($class->id) ?? collect())->map(fn (TeacherAssignment $a) => $a->subject)->filter(fn ($s) => $s !== null && $s->is_active)->unique('id')->sortBy('name')->values();
            foreach ($subjects as $subject) {
                $row['roles'][] = $subject->name;
                if ($termId === 0) {
                    continue;
                }
                $isCpa = $subject->subject_type === 'CPA' && in_array('cpa', $kinds, true);
                if ($isCpa) {
                    if ($this->cpa->allowed($user, $termId, $class->id, $subject->id) && ($count = $this->cpaCount($user, $class, $subject->id)) !== null) {
                        $ratingKinds['cpa'] = true;
                        $row['ratings'] = $this->add($row['ratings'], $count);
                        $this->tally($totals, 'ratings', $count, $entered, $expected);
                        $this->line($todo, "cpa-{$class->id}-{$subject->id}", "{$count['missing']} CPA ratings missing", "{$name}, {$subject->name}", "/assessment/cpa?class_id={$class->id}&subject_id={$subject->id}", 'CPA ratings', $count);
                    }
                } elseif (in_array('numeric', $kinds, true) && $this->marks->allowed($user, $termId, $class->id, $subject->id) && ($count = $this->markCount($user, $class, $subject->id)) !== null) {
                    $row['marks'] = $this->add($row['marks'], $count);
                    $this->tally($totals, 'marks', $count, $entered, $expected);
                    $this->line($todo, "marks-{$class->id}-{$subject->id}", "{$count['missing']} marks still to enter", "{$name}, {$subject->name}", "/assessment/marks?class_id={$class->id}&subject_id={$subject->id}", 'Marks entry', $count);
                }
                // Primary teachers never get a subject-comments count: primary subjects carry no subject comments.
                if ($level === 'secondary' && ($offered = $commentSubjects->get($class->id)) && in_array($subject->id, array_map('intval', array_column($offered['subjects'] ?? [], 'id')), true)) {
                    $count = $this->commentCount($user, $class->id, true, $subject->id);
                    if ($count !== null) {
                        $commentKinds['subject'] = true;
                        $row['comments'] = $this->add($row['comments'], $count);
                    }
                    if ($count !== null && $count['missing'] > 0) {
                        $totals['comments'] += $count['missing'];
                        $todo[] = ['key' => "subject-comments-{$class->id}-{$subject->id}", 'label' => "{$count['missing']} subject comments to write", 'hint' => "{$name}, {$subject->name}", 'href' => "/assessment/comments/subject?class_id={$class->id}&subject_id={$subject->id}", 'action' => 'Comments'];
                    }
                }
            }

            if (in_array('skill', $kinds, true) && $termId !== 0 && $this->skills->allowed($user, $termId, $class->id) && ($count = $this->skillCount($user, $class->id)) !== null) {
                $ratingKinds['skill'] = true;
                $row['ratings'] = $this->add($row['ratings'], $count);
                $this->tally($totals, 'ratings', $count, $entered, $expected);
                $this->line($todo, "skills-{$class->id}", "{$count['missing']} skill ratings missing", $name, "/assessment/skills?class_id={$class->id}", 'Skill ratings', $count);
            }

            if (in_array($class->id, $commentClasses, true)) {
                $count = $this->commentCount($user, $class->id, false, null);
                if ($count !== null) {
                    $commentKinds['class'] = true;
                    $row['comments'] = $this->add($row['comments'], $count);
                    if ($count['missing'] > 0) {
                        $totals['comments'] += $count['missing'];
                        $todo[] = ['key' => "comments-{$class->id}", 'label' => "{$count['missing']} class comments to write", 'hint' => $name, 'href' => "/assessment/comments/class?class_id={$class->id}", 'action' => 'Comments'];
                    }
                }
            }
            $rows[] = $row;
        }
        $totals['students'] = count($seen);

        return [
            'classes' => $rows,
            'totals' => $totals,
            'todo' => $todo,
            'progress' => $expected > 0 ? ['entered' => $entered, 'expected' => $expected] : null,
            'actions' => $this->actions($rows, $canRecord, array_keys($ratingKinds), array_keys($commentKinds)),
            'roles' => $this->roleChips($user),
        ];
    }

    /**
     * @param  Collection<int, SchoolClass>  $classes
     * @return array{0: array<int, string>, 1: bool} class id => 'recorded' | 'to_record' | 'none', and whether the person may record any of them
     */
    private function registers(User $user, Collection $classes): array
    {
        if ($classes->isEmpty() || ! $user->can('attendance.daily.view')) {
            return [[], false];
        }
        $access = new AttendanceAccess($user);
        $mine = $classes->filter(fn (SchoolClass $c) => $access->canView($c))->values();
        if ($mine->isEmpty()) {
            return [[], false];
        }
        $record = $mine->contains(fn (SchoolClass $c) => $access->canRecord($c));
        $day = $this->snapshot->day($mine, SchoolCalendar::today());
        $out = [];
        foreach ($mine as $class) {
            $out[$class->id] = 'none';
        }
        if ($day['state'] !== 'ready') {
            return [$out, $record];
        }
        foreach ($day['rows'] as $r) {
            $out[(int) $r['class_id']] = $r['students'] === 0 ? 'none' : ($r['not_recorded'] > 0 ? 'to_record' : 'recorded');
        }

        return [$out, $record];
    }

    /** @return array{filled: int, expected: int, missing: int}|null */
    private function markCount(User $user, SchoolClass $class, int $subjectId): ?array
    {
        $grid = $this->marks->build($user, null, $class->id, $subjectId)['grid'];
        if ($grid['state'] !== 'ready' || ! $grid['editable']) {
            return null;
        }
        $filled = 0;
        foreach ($grid['students'] as $s) {
            foreach ((array) $s['cells'] as $cell) {
                $filled += $cell['value'] !== null ? 1 : 0;
            }
        }

        return $this->shape($filled, count($grid['students']) * count($grid['columns']));
    }

    /** @return array{filled: int, expected: int, missing: int}|null */
    private function cpaCount(User $user, SchoolClass $class, int $subjectId): ?array
    {
        $grid = $this->cpa->build($user, $class->id, $subjectId)['grid'];
        if ($grid['state'] !== 'ready' || ! $grid['editable']) {
            return null;
        }
        $filled = $expected = 0;
        foreach ($grid['students'] as $s) {
            if ($s['locked']) {
                continue;
            }
            $expected += count($grid['columns']);
            foreach ($s['cells'] as $cell) {
                $filled += $cell['option_id'] !== null ? 1 : 0;
            }
        }

        return $this->shape($filled, $expected);
    }

    /** @return array{filled: int, expected: int, missing: int}|null */
    private function skillCount(User $user, int $classId): ?array
    {
        $grid = $this->skills->build($user, $classId)['grid'];
        if ($grid['state'] !== 'ready' || ! $grid['editable']) {
            return null;
        }
        $shown = [];
        foreach ($grid['categories'] as $category) {
            foreach ($category['competencies'] as $competency) {
                $shown[(int) $competency['id']] = true;
            }
        }
        $filled = $expected = 0;
        foreach ($grid['students'] as $s) {
            if ($s['locked']) {
                continue;
            }
            $expected += count($shown);
            foreach ($s['cells'] as $competencyId => $cell) {
                $filled += $cell['option_id'] !== null && isset($shown[(int) $competencyId]) ? 1 : 0;
            }
        }

        return $this->shape($filled, $expected);
    }

    /** @return array{filled: int, expected: int, missing: int}|null */
    private function commentCount(User $user, int $classId, bool $subjectKind, ?int $subjectId): ?array
    {
        $grid = $this->comments->build($user, $subjectKind, $classId, $subjectId)['grid'];
        if ($grid['state'] !== 'ready' || ! $grid['editable']) {
            return null;
        }
        $field = $subjectKind ? 'strengths' : 'class_teacher_notes';
        $filled = $expected = 0;
        foreach ($grid['students'] as $s) {
            if ($s['locked']) {
                continue;
            }
            $expected++;
            $filled += trim((string) ($s['cell'][$field] ?? '')) !== '' ? 1 : 0;
        }

        return $this->shape($filled, $expected);
    }

    /** @return array{filled: int, expected: int, missing: int} */
    private function shape(int $filled, int $expected): array
    {
        return ['filled' => $filled, 'expected' => $expected, 'missing' => max(0, $expected - $filled)];
    }

    /**
     * @param  array{filled: int, expected: int}|null  $sum
     * @param  array{filled: int, expected: int}  $count
     * @return array{filled: int, expected: int}
     */
    private function add(?array $sum, array $count): array
    {
        return ['filled' => ($sum['filled'] ?? 0) + $count['filled'], 'expected' => ($sum['expected'] ?? 0) + $count['expected']];
    }

    /**
     * @param  array<string, int|null>  $totals
     * @param  array{filled: int, expected: int, missing: int}  $count
     */
    private function tally(array &$totals, string $key, array $count, int &$entered, int &$expected): void
    {
        $totals[$key] += $count['missing'];
        $entered += $count['filled'];
        $expected += $count['expected'];
    }

    /**
     * @param  list<array<string, string>>  $todo
     * @param  array{filled: int, expected: int, missing: int}  $count
     */
    private function line(array &$todo, string $key, string $label, string $hint, string $href, string $action, array $count): void
    {
        if ($count['missing'] > 0) {
            $todo[] = ['key' => $key, 'label' => $label, 'hint' => $hint, 'href' => $href, 'action' => $action];
        }
    }

    /**
     * Only the actions this person may use, each one a page the grids and registers already allow them to open.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $ratingKinds
     * @param  list<string>  $commentKinds
     * @return list<array{key: string, label: string, href: string}>
     */
    private function actions(array $rows, bool $canRecord, array $ratingKinds, array $commentKinds): array
    {
        $has = fn (string $key) => collect($rows)->contains(fn ($r) => $r[$key] !== null);
        $out = [];
        if ($canRecord) {
            $out[] = ['key' => 'attendance', 'label' => 'Take attendance', 'href' => '/attendance/register'];
        }
        if ($has('marks')) {
            $out[] = ['key' => 'marks', 'label' => 'Enter marks', 'href' => '/assessment/marks'];
        }
        if (in_array('cpa', $ratingKinds, true)) {
            $out[] = ['key' => 'cpa', 'label' => 'CPA ratings', 'href' => '/assessment/cpa'];
        }
        if (in_array('skill', $ratingKinds, true)) {
            $out[] = ['key' => 'skills', 'label' => 'Skill ratings', 'href' => '/assessment/skills'];
        }
        if (in_array('class', $commentKinds, true)) {
            $out[] = ['key' => 'comments', 'label' => 'Class comments', 'href' => '/assessment/comments/class'];
        }
        if (in_array('subject', $commentKinds, true)) {
            $out[] = ['key' => 'subject-comments', 'label' => 'Subject comments', 'href' => '/assessment/comments/subject'];
        }

        return $out;
    }

    /** @return list<string> */
    private function roleChips(User $user): array
    {
        return $user->getRoleNames()->map(fn (string $r) => ucwords(str_replace('_', ' ', $r)))->values()->all();
    }
}
