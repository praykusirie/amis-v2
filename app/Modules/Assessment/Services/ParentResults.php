<?php

namespace App\Modules\Assessment\Services;

use App\Models\User;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * THE read path for a guardian's view of results (Phase 7 portal, Phase 4 cards sent to parents). Read only, no page, no audit, and it
 * logs nothing. A result reaches a parent only when ALL hold, evaluated per child and per (level term, section):
 *  - the pupil is linked to this user through guardian_student (guardians.user_id) and has not left;
 *  - the section's result_releases row is released (the freeze finished) and not withdrawn: a freezing release shows nothing;
 *  - ReleaseHold (the Phase 10 fee hold) does not hold that child for that term;
 *  - it is the latest snapshot version of the pupil and subject. Corrections, reasons and older versions are never returned.
 *  - 4d: where report cards are open for the (level term, section), the pupil's card must be published or sent; Term 1 (no open row) is untouched.
 * Numeric results only: ratings and comments arrive with the report card (Phase 4). Two queries however many children there are
 * (pupils, then results joined to subject, release and the card gate), plus one ReleaseHold call per level term. Staff screens do not use this class.
 */
class ParentResults
{
    public function __construct(private ReleaseHold $holds) {}

    /**
     * @param  list<int>|null  $studentIds  narrow to these pupils; ids the user is not a guardian of are ignored
     * @return array<int, array{id: int, name: string, results: array<int, array<int, array<string, mixed>>>}> pupil id => name and results (level term id => subject id => result)
     */
    public function forGuardian(User $parent, ?array $studentIds = null): array
    {
        Gate::forUser($parent)->authorize('viewOwnChildren', ResultSnapshot::class);

        $children = DB::table('students')
            ->join('guardian_student', 'guardian_student.student_id', '=', 'students.id')
            ->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
            ->where('guardians.user_id', $parent->id)->where('students.status', 'active')
            ->when($studentIds !== null, fn ($q) => $q->whereIn('students.id', $studentIds))
            ->distinct()->orderBy('students.last_name')->orderBy('students.first_name')->orderBy('students.id')
            ->get(['students.id', 'students.first_name', 'students.last_name']);
        $out = [];
        foreach ($children as $child) {
            $out[(int) $child->id] = ['id' => (int) $child->id, 'name' => "{$child->first_name} {$child->last_name}", 'results' => []];
        }
        if ($out === []) {
            return [];
        }

        $rows = DB::table('result_snapshots as s')
            ->join('subjects as sub', 'sub.id', '=', 's.subject_id')
            ->join('result_releases as r', fn ($j) => $j->on('r.level_term_id', '=', 's.level_term_id')->on('r.section_id', '=', 'sub.section_id'))
            ->where('r.status', 'released')->whereNull('r.withdrawn_at')
            ->whereIn('s.student_id', array_keys($out))
            // 4d: where report cards are OPEN for this (level term, section), the numbers wait for the pupil's published (or sent) card. A term whose cards
            // are not open (Term 1, the frozen archive) has no open row and is untouched. Part of this one query: no extra round trip per child.
            ->where(fn ($q) => $q->whereNotExists(fn ($g) => $g->from('report_card_terms as ct')->whereColumn('ct.level_term_id', 's.level_term_id')
                ->whereColumn('ct.section_id', 'sub.section_id')->where('ct.mode', 'open'))
                ->orWhereExists(fn ($c) => $c->from('report_cards as rc')->whereColumn('rc.student_id', 's.student_id')->whereColumn('rc.level_term_id', 's.level_term_id')
                    ->whereIn('rc.status', ReportCard::LIVE)))
            ->orderBy('s.snapshot_version')
            ->get(['s.student_id', 's.level_term_id', 's.subject_id', 'sub.name as subject', 'sub.section_id', 's.result_type', 's.payload']);

        // Rows run oldest version first, so the last row of a pupil, term and subject is the latest.
        $latest = [];
        foreach ($rows as $row) {
            $latest[$row->student_id][$row->level_term_id][$row->subject_id] = $row;
        }
        $held = [];
        foreach (collect($latest)->flatMap(fn ($terms) => array_keys($terms))->unique() as $levelTermId) {
            $held[$levelTermId] = array_flip($this->holds->heldStudentIds((int) $levelTermId, array_keys($out)));
        }
        foreach ($latest as $studentId => $terms) {
            foreach ($terms as $levelTermId => $subjects) {
                if (isset($held[$levelTermId][$studentId])) {
                    continue;
                }
                foreach ($subjects as $subjectId => $row) {
                    $out[$studentId]['results'][$levelTermId][$subjectId] = [
                        'subject' => $row->subject, 'section_id' => (int) $row->section_id, 'result_type' => $row->result_type,
                        ...json_decode($row->payload, true),
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Which level terms of which pupils a guardian may see (pupil id => level term ids), exactly the terms that `forGuardian` returns results for.
     *
     * @param  list<int>|null  $studentIds
     * @return array<int, list<int>>
     */
    public function visibleTermIds(User $parent, ?array $studentIds = null): array
    {
        return array_map(fn (array $child) => array_map('intval', array_keys($child['results'])), $this->forGuardian($parent, $studentIds));
    }

    /**
     * One child, for a pupil page. Refused (403) unless the user is a guardian of exactly this pupil; null when the pupil has left.
     *
     * @return array{id: int, name: string, results: array<int, array<int, array<string, mixed>>>}|null
     */
    public function forChild(User $parent, int $studentId): ?array
    {
        Gate::forUser($parent)->authorize('viewForGuardian', [ResultSnapshot::class, $studentId]);

        return $this->forGuardian($parent, [$studentId])[$studentId] ?? null;
    }
}
