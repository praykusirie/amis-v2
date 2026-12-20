<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\Term1Placement;
use App\Modules\Legacy\Services\V1Term1Rows;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\MarkValue;
use App\Modules\Legacy\Support\Reporter;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;
use Illuminate\Support\Facades\DB;

/**
 * [13c R32, owner addition] Runs BEFORE term1-marks. A class with no optional-subject rows at all (expected: Year 11A) whose students
 * have Term 1 marks in optional subjects gets those rows made from the marks: a student with a mark in an optional subject takes it.
 * Needs a signed `optfrommarks` yes per class. Never overwrites a row, never makes a subject optional, counts and ids only.
 * After it runs the class has rows, so it is no longer eligible and a rerun is quiet.
 * [follow-up] A class that already has optional rows gets a (student, optional subject) pair that has Term 1 marks but no row through a signed
 * `optpairfrommarks` row per class and subject. Same rules: nothing is overwritten, a pair held under another class is left, counts and ids only.
 */
class Term1OptionalStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        $map = new IdMap('v1');
        $rows = new V1Term1Rows($c, $scope, $map);
        $pl = new Term1Placement($scope);
        $optional = DB::table('subjects')->where('is_optional', true)->pluck('id')->flip()->all();

        /** @var array<int, array<string, array{0: int, 1: int, 2: list<string>}>> $found class => "student|subject" => [student, subject, refs] */
        $found = [];
        $rows->eachChunk([], [], function (array $batch) use ($pl, $map, $optional, $r, &$found): void {
            $pl->load(array_values(array_filter(array_column($batch, 'student'))));
            foreach ($batch as $b) {
                $student = $b['student'];
                if ($student === null) {
                    $r->count('optional', 'STUDENT_NOT_IMPORTED', 1, $b['ref']);

                    continue;
                }
                $p = $pl->placement($student);
                if ($p === null) {
                    $r->count('optional', 'NO_ENROLMENT', 1, $b['ref']);

                    continue;
                }
                $subject = V1Term1MarksStep::subjectId($pl, $map, $student, $b['v1subject']);
                if ($subject === null || ! isset($optional[$subject])) {
                    continue;
                }
                if (array_filter($b['cells'], fn ($v) => MarkValue::parse($v)[0] === 'ok') !== []) {
                    $found[$p['class']]["{$student}|{$subject}"] = [$student, $subject, $b['ref']];
                }
            }
        });

        $plan = [];
        $eligible = [];
        $pairPlan = [];
        foreach ($found as $class => $pairs) {
            // Rows this step wrote earlier keep the class in the plan, so a signed file stays valid on the rerun (lesson 28); any other row means "has rows".
            if ($this->hasRows($scope->year->id, $class) && ! $this->wroteBefore($class)) {
                $r->count('optional', 'OPTFROMMARKS_CLASS_HAS_ROWS', 1, "class:{$class}");
                $this->planPairs($scope->year->id, $class, $pairs, $plan, $pairPlan, $r);

                continue;
            }
            // A class this step filled earlier can gain pairs later (ICT after the alias); only the pair review can add them.
            if ($this->wroteBefore($class)) {
                $this->planPairs($scope->year->id, $class, $pairs, $plan, $pairPlan, $r);
            }
            $eligible[$class] = $pairs;
            ksort($eligible[$class]);
            $students = count(array_unique(array_column($pairs, 0)));
            $plan[] = ReviewFlow::row('optfrommarks', "class-{$class}", "{$students} student(s), ".count($pairs).' optional subject pair(s) from Term 1 marks; subject ids '.implode(',', array_unique(array_column($pairs, 1))), (string) $class);
            $r->count('optional', 'OPTFROMMARKS_PAIRS', count($pairs), "class:{$class}");
        }
        $decisions = ReviewFlow::run($c, 'term1-optional-v1-review.csv', $plan);
        if (! $c->apply) {
            return;
        }
        ReviewFile::requireDecisions($decisions, $plan, 'optfrommarks', ['yes', 'no']);
        ReviewFile::requireDecisions($decisions, $plan, 'optpairfrommarks', ['yes', 'no']);
        $this->applyPairs($c, $scope->year->id, $decisions, $pairPlan);

        foreach ($eligible as $class => $pairs) {
            if (($decisions["optfrommarks|class-{$class}"] ?? '') !== 'yes') {
                $r->count('optional', 'OPTFROMMARKS_DECLINED', 1, "class:{$class}");

                continue;
            }
            if ($this->hasRows($scope->year->id, $class)) {
                $r->count('optional', 'OPTFROMMARKS_CLASS_HAS_ROWS', 1, "class:{$class}");

                continue;
            }
            DB::transaction(function () use ($c, $scope, $class, $pairs, $r): void {
                $have = DB::table('student_subjects')->where('academic_year_id', $scope->year->id)->whereIn('student_id', array_unique(array_column($pairs, 0)))
                    ->get(['student_id', 'subject_id'])->mapWithKeys(fn ($t) => ["{$t->student_id}|{$t->subject_id}" => true])->all();
                $now = now();
                $insert = [];
                foreach ($pairs as $key => [$student, $subject]) {
                    if (isset($have[$key])) {
                        $r->count('optional', 'OPTIONAL_EXISTS');

                        continue;
                    }
                    $insert[] = ['student_id' => $student, 'subject_id' => $subject, 'class_id' => $class, 'academic_year_id' => $scope->year->id,
                        'assigned_by' => null, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                }
                foreach (array_chunk($insert, 500) as $chunk) {
                    DB::table('student_subjects')->insert($chunk);
                }
                $r->count('optional', 'OPTIONAL_CREATED', count($insert), "class:{$class}");
                AuditService::log($c->actor, 'legacy.student_subjects_from_marks', 'student_subject', "class:{$class}", null,
                    ['count' => count($insert), 'class_id' => $class, 'year_id' => $scope->year->id, 'source' => 'v1']);
            });
        }
    }

    private function hasRows(int $year, int $class): bool
    {
        return DB::table('student_subjects')->where('academic_year_id', $year)->where('class_id', $class)->exists();
    }

    private function wroteBefore(int $class): bool
    {
        return DB::table('audit_events')->where('action', 'legacy.student_subjects_from_marks')->where('entity_id', "class:{$class}")->exists();
    }

    /**
     * One review row per (class, subject) with a mark and a missing row. A pair this step wrote keeps its row in the plan, so the signed file
     * stays valid on the rerun (lesson 28); the row text counts marked pairs from the source only.
     *
     * @param  array<string, array{0: int, 1: int, 2: mixed}>  $pairs
     * @param  list<array<string, string>>  $plan
     * @param  array<string, array{class: int, subject: int, list: list<array{0: int, 1: int}>}>  $pairPlan
     */
    private function planPairs(int $year, int $class, array $pairs, array &$plan, array &$pairPlan, Reporter $r): void
    {
        $bySubject = [];
        foreach ($pairs as [$student, $subject]) {
            $bySubject[$subject][] = [$student, $subject];
        }
        ksort($bySubject);
        foreach ($bySubject as $subject => $list) {
            $have = DB::table('student_subjects')->where('academic_year_id', $year)->where('subject_id', $subject)->whereIn('student_id', array_column($list, 0))->pluck('student_id')->flip()->all();
            $missing = array_values(array_filter($list, fn ($p) => ! isset($have[$p[0]])));
            $key = "pair-{$class}-{$subject}";
            if ($missing === [] && ! $this->wrotePair($key)) {
                continue;
            }
            $plan[] = ReviewFlow::row('optpairfrommarks', $key, count($list).' student(s) with Term 1 marks in this optional subject', (string) $class, '', '', "class={$class};subject={$subject}");
            $pairPlan[$key] = ['class' => $class, 'subject' => $subject, 'list' => $list];
            $r->count('optional', 'OPTPAIR_WITH_MARKS', count($list), "class:{$class}-subject:{$subject}");
            $r->count('optional', 'OPTPAIR_MISSING', count($missing), "class:{$class}-subject:{$subject}");
        }
    }

    /**
     * @param  array<string, string>  $decisions
     * @param  array<string, array{class: int, subject: int, list: list<array{0: int, 1: int}>}>  $pairPlan
     */
    private function applyPairs(ImportContext $c, int $year, array $decisions, array $pairPlan): void
    {
        $r = $c->report;
        foreach ($pairPlan as $key => $x) {
            if (($decisions["optpairfrommarks|{$key}"] ?? '') !== 'yes') {
                $r->count('optional', 'OPTPAIR_DECLINED', 1, "class:{$x['class']}-subject:{$x['subject']}");

                continue;
            }
            DB::transaction(function () use ($c, $year, $key, $x, $r): void {
                $have = DB::table('student_subjects')->where('academic_year_id', $year)->where('subject_id', $x['subject'])->whereIn('student_id', array_column($x['list'], 0))->pluck('student_id')->flip()->all();
                // A pair made before and removed since (by staff, in the app) stays removed.
                $made = DB::table('audit_events')->where('action', 'legacy.student_subjects_pair_from_marks')->where('entity_id', $key)->pluck('after_json')
                    ->map(fn ($j) => (array) (json_decode((string) $j, true)['student_ids'] ?? []))->collapse()->flip()->all();
                $now = now();
                $insert = [];
                foreach ($x['list'] as [$student, $subject]) {
                    if (isset($have[$student])) {
                        $r->count('optional', 'OPTIONAL_EXISTS');

                        continue;
                    }
                    if (isset($made[$student])) {
                        $r->count('optional', 'OPTPAIR_REMOVED_KEPT');

                        continue;
                    }
                    $insert[] = ['student_id' => $student, 'subject_id' => $subject, 'class_id' => $x['class'], 'academic_year_id' => $year,
                        'assigned_by' => null, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                }
                if ($insert === []) {
                    return;
                }
                foreach (array_chunk($insert, 500) as $chunk) {
                    DB::table('student_subjects')->insert($chunk);
                }
                $r->count('optional', 'OPTPAIR_CREATED', count($insert), "class:{$x['class']}-subject:{$x['subject']}");
                AuditService::log($c->actor, 'legacy.student_subjects_pair_from_marks', 'student_subject', $key, null,
                    ['count' => count($insert), 'class_id' => $x['class'], 'subject_id' => $x['subject'], 'year_id' => $year, 'source' => 'v1',
                        'student_ids' => array_column($insert, 'student_id')]);
            });
        }
    }

    private function wrotePair(string $key): bool
    {
        return DB::table('audit_events')->where('action', 'legacy.student_subjects_pair_from_marks')->where('entity_id', $key)->exists();
    }
}
