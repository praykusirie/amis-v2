<?php

namespace Database\Seeders\Demo;

use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Models\AuditEvent;
use RuntimeException;

/**
 * The end-of-run check for what was inserted in batches: the frozen results equal what CalculationService makes of
 * the marks, and the released state is the real job's (its own audit event), not rows this seeder wrote.
 * Output is counts only.
 */
final class DemoCheck
{
    public function __construct(private DemoContext $c, private CalculationService $calculation) {}

    /** @return array{pupils: int, results: int, releases: int} */
    public function run(): array
    {
        $releases = ResultRelease::whereIn('level_term_id', [$this->c->levelTerm(1, 'primary')->id, $this->c->levelTerm(1, 'secondary')->id])->get();
        $released = $releases->filter(fn (ResultRelease $r) => $r->status === 'released' && $r->released_at !== null && $r->pupils_done === $r->pupils_total);
        $byJob = AuditEvent::where('action', 'results.released')->whereIn('entity_id', $releases->map(fn (ResultRelease $r) => (string) $r->id))->count();
        if ($released->count() !== 5 || $byJob !== 5 || ResultSnapshot::doesntExist()) {
            throw new RuntimeException("Self-check failed: {$released->count()} of 5 sections released, {$byJob} by the release job.");
        }

        $pupils = 0;
        $compared = 0;
        $different = 0;
        // Every seventh pupil, which reaches every class of more than a handful.
        $sample = array_values(array_filter($this->c->students, fn (int $i) => $i % 7 === 0, ARRAY_FILTER_USE_KEY));
        foreach (['primary', 'secondary'] as $level) {
            $levelTerm = $this->c->levelTerm(1, $level);
            $ids = array_map(fn ($s) => $s->id, $sample);
            $frozen = $this->calculation->frozenResults($levelTerm->id, $ids);
            foreach ($this->calculation->liveResults($levelTerm->id, $ids) as $studentId => $subjects) {
                $pupils++;
                foreach ($subjects as $subjectId => $live) {
                    $compared++;
                    $snapshot = $frozen[$studentId][$subjectId] ?? null;
                    $different += $snapshot === null || [$snapshot['final'], $snapshot['grade']] != [$live['final'], $live['grade']] ? 1 : 0;
                }
            }
        }
        if ($compared === 0 || $different > 0) {
            throw new RuntimeException("Self-check failed: {$different} of {$compared} frozen results differ from the calculation.");
        }

        return ['pupils' => $pupils, 'results' => $compared, 'releases' => $released->count()];
    }
}
