<?php

namespace App\Modules\Reporting\Services;

use App\Models\User;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * THE read path for a guardian's report cards, as ParentResults is for numbers. Read only, no audit (the download controller audits). A card
 * reaches a guardian only when ALL hold: the pupil is linked to this user through guardian_student (guardians.user_id) and is active; the card's
 * status is published or sent; it is the NEWEST such version of that pupil and term; its PDF is ready; ReleaseHold (the Phase 10 fee hold) does
 * not hold the pupil. Drafts, approved-only, unpublished, superseded and stale-but-never-published cards are never returned, and neither is the
 * payload (names, marks, comments). Signed expiring links are 4e.
 */
class ParentReportCards
{
    public function __construct(private ReleaseHold $holds) {}

    /**
     * @return list<array{uuid: string, student_id: int, student: string, level_term_id: int, term: string, published_on: string}>
     */
    public function forGuardian(User $parent, ?string $uuid = null): array
    {
        Gate::forUser($parent)->authorize('viewOwnChildren', ReportCard::class);

        $rows = DB::table('report_cards as c')
            ->join('students as s', 's.id', '=', 'c.student_id')
            ->join('guardian_student as gs', 'gs.student_id', '=', 's.id')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->join('level_terms as lt', 'lt.id', '=', 'c.level_term_id')
            ->join('terms as t', 't.id', '=', 'lt.term_id')
            ->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->where('g.user_id', $parent->id)->where('s.status', 'active')
            ->whereIn('c.status', ReportCard::LIVE)->where('c.render_state', 'ready')->whereNotNull('c.pdf_path')
            ->whereNotExists(fn ($q) => $q->from('report_cards as n')->whereColumn('n.student_id', 'c.student_id')->whereColumn('n.level_term_id', 'c.level_term_id')
                ->whereIn('n.status', ReportCard::LIVE)->whereColumn('n.version', '>', 'c.version'))
            ->when($uuid !== null, fn ($q) => $q->where('c.uuid', $uuid))
            ->distinct()->orderBy('s.last_name')->orderBy('s.first_name')->orderBy('s.id')->orderByDesc('c.level_term_id')
            ->get(['c.uuid', 'c.student_id', 's.first_name', 's.last_name', 'c.level_term_id', 't.name as term', 'y.year_label', 'c.published_at']);

        $held = [];
        foreach ($rows->groupBy('level_term_id') as $levelTermId => $group) {
            $held[$levelTermId] = array_flip($this->holds->heldStudentIds((int) $levelTermId, $group->pluck('student_id')->map(fn ($id) => (int) $id)->all()));
        }

        return $rows->reject(fn ($r) => isset($held[$r->level_term_id][$r->student_id]))->map(fn ($r) => [
            'uuid' => $r->uuid, 'student_id' => (int) $r->student_id, 'student' => "{$r->first_name} {$r->last_name}", 'level_term_id' => (int) $r->level_term_id,
            'term' => "{$r->year_label} - {$r->term}", 'published_on' => $r->published_at === null ? '' : date('j M Y', strtotime((string) $r->published_at)),
        ])->values()->all();
    }

    /** One card by its uuid, or null: another family's, an unpublished, a superseded or a held card all read as "not there". */
    public function find(User $parent, string $uuid): ?ReportCard
    {
        $hit = $this->forGuardian($parent, $uuid)[0] ?? null;

        return $hit === null ? null : ReportCard::select(['id', 'uuid', 'student_id', 'level_term_id', 'version', 'pdf_path'])->where('uuid', $hit['uuid'])->first();
    }
}
