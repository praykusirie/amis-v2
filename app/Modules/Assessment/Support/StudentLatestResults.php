<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Policies\ResultSnapshotPolicy;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * The staff view of one pupil's newest released results, for the profile card. Read only, no audit.
 *
 * Who: whoever ResultSnapshotPolicy::staffSectionIds allows, per section of the subject (admins every section; heads and deputies their own;
 * everyone else gets null). What: only snapshots of a released, not withdrawn section release, the latest version of each subject, for the
 * newest term that has any. Only subject, mark and grade or descriptor are returned: no overall figure, rank, parts or comments.
 * Unlike ParentResults this does NOT apply the Phase 10 fee hold or the report card publish gate: those protect what a parent may see, not
 * what the school's own leaders may see. One query however many subjects.
 */
final class StudentLatestResults
{
    public function __construct(private readonly ResultSnapshotPolicy $policy) {}

    /**
     * @return array{term: string, rows: list<array{subject: string, mark: int|float|string|null, grade: string|null}>}|null
     */
    public function for(User $viewer, Student $student): ?array
    {
        $sections = $this->policy->staffSectionIds($viewer);
        if ($sections === []) {
            return null;
        }

        $rows = DB::table('result_snapshots as s')
            ->join('subjects as sub', 'sub.id', '=', 's.subject_id')
            ->join('result_releases as r', fn ($j) => $j->on('r.level_term_id', '=', 's.level_term_id')->on('r.section_id', '=', 'sub.section_id'))
            ->join('level_terms as lt', 'lt.id', '=', 's.level_term_id')
            ->join('terms as t', 't.id', '=', 'lt.term_id')
            ->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->where('s.student_id', $student->id)
            ->where('r.status', 'released')->whereNull('r.withdrawn_at')
            ->when($sections !== true, fn ($q) => $q->whereIn('sub.section_id', $sections))
            ->get(['s.level_term_id', 's.subject_id', 's.snapshot_version', 'sub.name as subject', 't.name as term', 't.start_date', 'y.year_label', 's.payload']);

        if ($rows->isEmpty()) {
            return null;
        }

        // Oldest first (by term start, then level term, then version), so the last row is the newest term and the last row of a subject is its latest version.
        $rows = $rows->sortBy([['start_date', 'asc'], ['level_term_id', 'asc'], ['snapshot_version', 'asc']])->values();
        $newest = $rows->last();
        $latest = [];
        foreach ($rows->where('level_term_id', $newest->level_term_id) as $row) {
            $latest[$row->subject_id] = $row;
        }

        $out = [];
        foreach ($latest as $row) {
            $payload = json_decode($row->payload, true) ?: [];
            $out[] = ['subject' => $row->subject, 'mark' => $payload['final'] ?? null, 'grade' => $payload['grade'] ?? ($payload['descriptor'] ?? null)];
        }
        usort($out, fn (array $a, array $b) => strcmp($a['subject'], $b['subject']));

        return ['term' => "{$newest->year_label} - {$newest->term}", 'rows' => $out];
    }
}
