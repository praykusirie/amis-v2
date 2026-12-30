<?php

namespace App\Modules\Planning\Support;

use App\Models\User;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Collection;

/**
 * The leaders' view: every assigned class and subject pair the viewer may DECIDE for, with who is responsible and what is written, waiting, returned or
 * approved in one term. Two queries however many pairs there are. Only counts leave this class: never a topic, objective or any scheme text.
 * Only teaching rows count (assessment, break and holiday rows are not "missing" and not coverage).
 */
final class PlanningOverview
{
    public const CHIPS = ['missing', 'waiting', 'returned', 'complete'];

    /**
     * @return Collection<int, array{class_id: int, subject_id: int, class: string, section_id: int, section: string, subject: string, teachers: array<int, string>, teacher_count: int,
     *     total: int, written: int, submitted: int, approved: int, rejected: int, state: string, written_pct: int|null, approved_pct: int|null}>
     */
    public static function pairs(User $user, Term $term, bool $withNames): Collection
    {
        $access = PlanningAccess::for($user, (int) $term->academic_year_id);
        $assigned = TeacherAssignment::where('academic_year_id', $term->academic_year_id)->with(['schoolClass.yearGroup.section', 'subject', 'user:id,name'])->get()
            ->filter(fn (TeacherAssignment $a) => $access->canDecide($a->schoolClass))->groupBy(fn (TeacherAssignment $a) => "{$a->class_id}:{$a->subject_id}");

        $by = SchemeRow::where('term_id', $term->id)->whereIn('row_type', SchemeRow::COUNTED_TYPES)->whereIn('class_id', $assigned->map(fn ($g) => $g->first()->class_id)->unique()->all())
            ->selectRaw("class_id, subject_id, status, count(*) as n, sum(case when topic is not null and topic <> '' then 1 else 0 end) as written")
            ->groupBy('class_id', 'subject_id', 'status')->toBase()->get()->groupBy(fn ($r) => "{$r->class_id}:{$r->subject_id}");

        return $assigned->map(function (Collection $group, string $key) use ($by, $withNames): array {
            $a = $group->first();
            $rows = collect($by[$key] ?? []);
            $n = fn (string $status): int => (int) ($rows->firstWhere('status', $status)->n ?? 0);
            $total = (int) $rows->sum('n');
            $written = (int) $rows->sum('written');
            [$submitted, $approved, $rejected] = [$n('submitted'), $n('approved'), $n('rejected')];

            return [
                'class_id' => $a->class_id, 'subject_id' => $a->subject_id, 'class' => $a->schoolClass->display_name, 'section_id' => $a->schoolClass->yearGroup->section->id,
                'section' => $a->schoolClass->yearGroup->section->name, 'subject' => $a->subject->name,
                'teachers' => $withNames ? $group->map(fn (TeacherAssignment $t) => $t->user->name)->unique()->sort()->values()->all() : [],
                'teacher_count' => $group->pluck('user_id')->unique()->count(),
                'total' => $total, 'written' => $written, 'submitted' => $submitted, 'approved' => $approved, 'rejected' => $rejected,
                'state' => match (true) {
                    $total === 0 => 'not_set_up', $submitted > 0 => 'waiting', $rejected > 0 => 'returned', $approved === $total => 'complete',
                    $written === 0 => 'not_started', default => 'in_progress',
                },
                'written_pct' => $total === 0 ? null : (int) round(100 * $written / $total), 'approved_pct' => $total === 0 ? null : (int) round(100 * $approved / $total),
            ];
        })->sortBy([['class', 'asc'], ['subject', 'asc']])->values();
    }

    /**
     * Which chips a pair belongs to (a pair can be in several).
     *
     * @param  array{total: int, written: int, submitted: int, approved: int, rejected: int}  $p
     */
    public static function inChip(array $p, string $chip): bool
    {
        return match ($chip) {
            'missing' => $p['total'] === 0 || $p['written'] === 0,
            'waiting' => $p['submitted'] > 0,
            'returned' => $p['rejected'] > 0,
            'complete' => $p['total'] > 0 && $p['approved'] === $p['total'],
            default => true,
        };
    }
}
