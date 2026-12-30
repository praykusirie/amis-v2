<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * "Set up this term" for ONE class and subject: one draft row per teaching week (secondary) or per school day (primary), from the term's real
 * dates. A day (or a whole week) that falls in a school closure becomes a holiday row with the reason as its topic, so nobody retypes it.
 * Safe to click twice: rows are inserted with insertOrIgnore on the unique key, and only the rows that were created are counted.
 */
class SetUpSchemeAction
{
    private const TZ = 'Africa/Dar_es_Salaam';

    private const MAX_WEEKS = 30;

    /** @return int how many rows were created */
    public function execute(SchoolClass $class, Subject $subject, Term $term, User $actor): int
    {
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, $class, $subject, $term]);
        $class->loadMissing('yearGroup.section');
        $daily = EntryKinds::level($class->yearGroup->section->code) === 'primary';

        $start = Carbon::parse($term->start_date->format('Y-m-d'), self::TZ)->startOfDay();
        $end = Carbon::parse($term->end_date->format('Y-m-d'), self::TZ)->startOfDay();
        $closures = SchoolClosure::where('end_date', '>=', $start->toDateString())->where('start_date', '<=', $end->toDateString())->orderBy('start_date')->get(['start_date', 'end_date', 'reason']);
        $closed = function (Carbon $day) use ($closures): ?string {
            $d = $day->toDateString();

            return $closures->first(fn ($c) => $c->start_date->toDateString() <= $d && $c->end_date->toDateString() >= $d)?->reason;
        };

        $now = now();
        $base = [
            'academic_year_id' => $term->academic_year_id, 'term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
            'status' => 'draft', 'owner_id' => $actor->id, 'created_by' => $actor->id, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ];

        $rows = [];
        $monday = $start->copy()->startOfWeek(Carbon::MONDAY);
        for ($week = 1; $week <= self::MAX_WEEKS && $monday->lte($end); $week++, $monday->addWeek()) {
            $days = [];
            foreach (range(0, 4) as $i) {
                $day = $monday->copy()->addDays($i);
                if ($day->gte($start) && $day->lte($end)) {
                    $days[] = $day;
                }
            }
            if ($days === []) {
                continue;
            }
            if ($daily) {
                foreach ($days as $day) {
                    $reason = $closed($day);
                    $rows[] = $base + ['week_no' => $week, 'day_no' => (int) $day->dayOfWeekIso, 'week_start' => $day->toDateString(), 'week_end' => $day->toDateString(),
                        'row_type' => $reason === null ? 'teaching' : 'holiday', 'topic' => $reason === null ? null : mb_substr($reason, 0, 255)];
                }

                continue;
            }
            $reasons = array_map($closed, $days);
            $allClosed = ! in_array(null, $reasons, true);
            $rows[] = $base + ['week_no' => $week, 'day_no' => 0, 'week_start' => $days[0]->toDateString(), 'week_end' => end($days)->toDateString(),
                'row_type' => $allClosed ? 'holiday' : 'teaching', 'topic' => $allClosed ? mb_substr((string) $reasons[0], 0, 255) : null];
        }

        $created = 0;
        DB::transaction(function () use ($rows, &$created): void {
            foreach (array_chunk($rows, 100) as $chunk) {
                $created += DB::table('schemes_of_work')->insertOrIgnore($chunk);
            }
        });

        AuditService::log($actor, 'scheme.set_up', 'class', $class->id, null, ['subject_id' => $subject->id, 'term_id' => $term->id, 'rows_created' => $created]);

        return $created;
    }
}
