<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Services\TeachingWriter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * [13b B4, V1:stream_controller.php] Optional subjects a student holds: student_subject_assignments (rich rows) win; the legacy
 * student_subjects pairs count only for a student with no rich row. Only a subject the signed OPT row made optional is written,
 * in the class the student is enrolled in now; a student that was not imported is reported and added by a rerun later.
 * assigned_by stays empty (nobody assigned it in v2); assigned_at keeps the v1 time when there is one.
 */
class V1OptionalStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $setup = new TeachingSetup;
        $students = $map->all('student');
        $subjects = $map->all('subject');
        $known = $map->all('student_subject');
        $enrolled = DB::table('student_enrollments')->where('academic_year_id', $setup->year->id)->where('status', 'active')->pluck('class_id', 'student_id')->all();
        $optional = DB::table('subjects')->where('is_optional', true)->pluck('id')->flip()->all();
        $existing = DB::table('student_subjects')->where('academic_year_id', $setup->year->id)->get(['id', 'student_id', 'subject_id'])
            ->mapWithKeys(fn ($e) => ["{$e->student_id}|{$e->subject_id}" => (int) $e->id])->all();
        $classMap = $map->all('class');

        $rich = [];
        $candidates = [];
        foreach ($c->reader->all('student_subject_assignments', ['id', 'student_id', 'subject_id', 'class_id', 'assigned_at']) as $x) {
            $rich[(int) $x->student_id] = true;
            $candidates[] = [(int) $x->student_id, (int) $x->subject_id, (int) $x->class_id, $x->assigned_at, "optional:{$x->id}"];
        }
        if ($c->reader->has('student_subjects')) {
            foreach ($c->reader->all('student_subjects', ['student_id', 'subject_id'], 'student_id') as $x) {
                if (! isset($rich[(int) $x->student_id])) {
                    $candidates[] = [(int) $x->student_id, (int) $x->subject_id, 0, null, "optional-legacy:{$x->student_id}-{$x->subject_id}"];
                }
            }
        }

        $insert = [];
        $same = [];
        $seen = [];
        foreach ($candidates as [$v1Student, $v1Subject, $v1Class, $at, $ref]) {
            $student = $students[(string) $v1Student]['new_id'] ?? null;
            if ($student === null) {
                $r->count('optional', 'STUDENT_NOT_IMPORTED', 1, "student:{$v1Student}");

                continue;
            }
            $class = $enrolled[$student] ?? null;
            if ($class === null) {
                $r->count('optional', 'STUDENT_NOT_ENROLLED', 1, "student:{$v1Student}");

                continue;
            }
            if ($v1Class !== 0 && ($classMap[(string) $v1Class]['new_id'] ?? null) !== (int) $class) {
                $r->count('optional', 'OPT_STALE_CLASS', 1, $ref);

                continue;
            }
            $section = $setup->sectionOf((int) $class);
            $subject = $subjects["s{$v1Subject}-{$section}"]['new_id'] ?? null;
            if ($subject === null) {
                $r->count('optional', 'SUBJECT_NOT_IMPORTED', 1, "subject:{$v1Subject}");

                continue;
            }
            if (! isset($optional[$subject])) {
                $r->count('optional', 'OPTIONAL_NOT_SIGNED', 1, "subject:{$v1Subject}");

                continue;
            }
            $legacy = "so-{$v1Student}-{$v1Subject}";
            $sum = IdMap::checksum([$student, $subject, $class, $setup->year->id]);
            $pair = "{$student}|{$subject}";
            if (isset($known[$legacy])) {
                $r->count('optional', $known[$legacy]['checksum'] === $sum ? 'OPTIONAL_UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $ref);

                continue;
            }
            if (isset($existing[$pair]) || isset($seen[$pair])) {
                $r->count('optional', isset($existing[$pair]) ? 'OPTIONAL_EXISTS' : 'OPTIONAL_DUPLICATE', 1, $ref);
                $same[] = ['legacy_id' => $legacy, 'checksum' => $sum, 'pair' => $pair];

                continue;
            }
            $seen[$pair] = true;
            $r->count('optional', 'OPTIONAL_IMPORT', 1, $ref);
            $insert[] = ['legacy_id' => $legacy, 'checksum' => $sum, 'student_id' => $student, 'subject_id' => $subject, 'class_id' => (int) $class, 'at' => $at];
        }
        $r->line('expected after apply: +'.count($insert).' optional-subject row(s); '.count($same).' already there or duplicate (recorded in the map, not added)');
        if (! $c->apply) {
            return;
        }

        TeachingWriter::requireRows(['students' => array_column($insert, 'student_id'), 'subjects' => array_column($insert, 'subject_id'), 'classes' => array_column($insert, 'class_id')]);
        foreach (array_chunk($insert, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $map, $chunk, $setup): void {
                $now = now();
                DB::table('student_subjects')->insert(array_map(fn ($i) => [
                    'student_id' => $i['student_id'], 'subject_id' => $i['subject_id'], 'class_id' => $i['class_id'], 'academic_year_id' => $setup->year->id,
                    'assigned_by' => null, 'assigned_at' => $i['at'] !== null ? Carbon::parse($i['at']) : $now, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
                $ids = DB::table('student_subjects')->where('academic_year_id', $setup->year->id)->whereIn('student_id', array_column($chunk, 'student_id'))
                    ->get(['id', 'student_id', 'subject_id'])->mapWithKeys(fn ($e) => ["{$e->student_id}|{$e->subject_id}" => (int) $e->id])->all();
                $map->put('student_subject', array_map(fn ($i) => ['legacy_id' => $i['legacy_id'], 'new_id' => $ids["{$i['student_id']}|{$i['subject_id']}"], 'checksum' => $i['checksum']], $chunk));
                AuditService::log($c->actor, 'legacy.student_subjects_imported', 'student_subject', 'chunk', null, ['count' => count($chunk), 'year_id' => $setup->year->id, 'legacy_ids' => array_column($chunk, 'legacy_id')]);
            });
        }
        $put = [];
        foreach ($same as $s) {
            $id = $existing[$s['pair']] ?? DB::table('student_subjects')->where('academic_year_id', $setup->year->id)->where('student_id', (int) explode('|', $s['pair'])[0])->where('subject_id', (int) explode('|', $s['pair'])[1])->value('id');
            if ($id !== null) {
                $put[] = ['legacy_id' => $s['legacy_id'], 'new_id' => (int) $id, 'checksum' => $s['checksum']];
            }
        }
        foreach (array_chunk($put, max(1, $c->chunk)) as $chunk) {
            $map->put('student_subject', $chunk);
        }
    }
}
