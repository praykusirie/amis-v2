<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\StudentWriter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyDob;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * [V1:schema students, student_enrollments, trash_items] v1 students with an active enrolment in the current year.
 * [USER] leavers (Transferred, Graduated) and trash are only counted. The live register wins over enrolment history.
 */
class V1StudentsStep
{
    public const SKIP_RATE_LIMIT = 0.05; // [USER Q4]

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $year = StudentWriter::currentYear();
        $v1Year = $c->reader->connection()->table('academic_years')->where('is_current', 1)->value('id') ?? throw new LegacyRefused('NO_CURRENT_YEAR_IN_V1');
        $classMap = $map->all('class');
        if ($classMap === []) {
            throw new LegacyRefused('STRUCTURE_NOT_IMPORTED');
        }
        $className = $c->reader->all('classes', ['id', 'class_name'])->pluck('class_name', 'id');
        $trashed = $c->reader->has('trash_items')
            ? $c->reader->connection()->table('trash_items')->where('entity_type', 'student')->whereIn('restore_state', ['trashed', 'partial', 'blocked'])->pluck('entity_id')->flip()
            : collect();
        $known = $map->all('student');
        $taken = DB::table('students')->pluck('id', 'admission_number')->mapWithKeys(fn ($id, $a) => [mb_strtolower($a) => $id])->all();
        $mappedNew = array_flip(array_column($known, 'new_id'));
        $seen = [];
        $ready = [];
        $considered = 0;
        $badData = 0;

        $c->reader->chunk('students', 'id', max(1, $c->chunk), ['*'], function ($students) use (&$ready, &$considered, &$badData, &$seen, $c, $r, $v1Year, $classMap, $className, $trashed, $known, $taken, $mappedNew) {
            $enrol = $c->reader->connection()->table('student_enrollments')->where('academic_year_id', $v1Year)->whereIn('student_id', $students->pluck('id'))->get()
                ->groupBy('student_id');
            foreach ($students as $s) {
                $id = "student:{$s->id}";
                $g = 'class '.preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($className[$s->class_id] ?? 'unknown'));
                $r->count($g, 'LEGACY');
                if ($trashed->has((string) $s->id)) {
                    $r->count($g, 'SKIP_TRASH', 1, $id);

                    continue;
                }
                $e = $enrol->get($s->id)?->sortBy(fn ($x) => strtolower((string) $x->status) === 'active' ? 0 : 1)->first();
                if ($e !== null) {
                    $st = strtolower((string) $e->status);
                    if (in_array($st, ['transferred', 'graduated'], true)) {
                        $r->count($g, 'SKIP_LEFT', 1, $id);

                        continue;
                    }
                    if ($st !== 'active') {
                        $r->count($g, 'SKIP_NOT_ACTIVE', 1, $id);

                        continue;
                    }
                    if ((int) $e->class_id !== (int) $s->class_id) {
                        $r->count('students', 'CLASS_MISMATCH', 1, $id);
                    }
                } else {
                    $r->count('students', 'NO_ENROLMENT_ROW');
                }
                $considered++;
                $raw = (string) $s->full_name;
                $name = Text::clean($raw);
                if ($name !== trim((string) preg_replace('/\s+/u', ' ', $raw))) {
                    $r->count('students', 'MOJIBAKE_REPAIRED');
                }
                if (Text::wordCount($name) >= 4) {
                    $r->count('students', 'NAME_4_PLUS_WORDS');
                }
                $adm = trim((string) $s->admission_no);
                $split = Text::splitName($name);
                $dob = LegacyDob::parse($s->dob);
                $gender = in_array($s->gender, ['M', 'F'], true) ? $s->gender : null;
                $classId = $classMap[(string) $s->class_id]['new_id'] ?? null;
                $sum = IdMap::checksum([$adm, $name, $dob['iso'], $gender, $s->house, $classId]);

                if (isset($known[(string) $s->id])) {
                    $r->count($g, $known[(string) $s->id]['checksum'] === $sum ? 'UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $id);

                    continue;
                }
                $hold = match (true) {
                    $adm === '' => 'NO_ADMISSION',
                    isset($seen[mb_strtolower($adm)]) || (isset($taken[mb_strtolower($adm)]) && ! isset($mappedNew[$taken[mb_strtolower($adm)]])) => 'ADMISSION_CLASH',
                    $classId === null => 'CLASS_UNMAPPED',
                    $split === null => 'NAME_NOT_SPLITTABLE',
                    mb_strlen($split[0]) > 100 || mb_strlen($split[1]) > 100 => 'NAME_TOO_LONG',
                    mb_strlen($adm) > 50 => 'ADMISSION_TOO_LONG',
                    $dob['code'] !== null => $dob['code'],
                    $gender === null => 'NO_GENDER',
                    default => null,
                };
                if ($hold !== null) {
                    $r->count($g, $hold, 1, $id);
                    if (str_starts_with($hold, 'DOB') || $hold === 'NO_DOB' || $hold === 'NO_GENDER') {
                        $badData++;
                    }

                    continue;
                }
                $seen[mb_strtolower($adm)] = true;
                $r->count($g, 'ADD', 1);
                $ready[] = ['legacy_id' => $s->id, 'checksum' => $sum, 'admission' => $adm, 'first' => $split[0], 'last' => $split[1],
                    'dob' => $dob['iso'], 'gender' => $gender, 'house' => $s->house !== null ? Text::clean($s->house) : null, 'class_id' => $classId];
            }
        });

        $rate = $considered > 0 ? $badData / $considered : 0.0;
        $r->line(sprintf('students considered %d, skipped for missing DOB/gender %d (%.1f%%)', $considered, $badData, $rate * 100));
        if ($rate > self::SKIP_RATE_LIMIT) {
            $r->count('students', 'STOP_ASK_SKIP_RATE');
            if ($c->apply) {
                throw new LegacyRefused('STOP_ASK_SKIP_RATE');
            }

            return;
        }
        if ($c->apply) {
            (new StudentWriter)->writeAll($c, $map, 'v1', $ready, $year);
        }
    }
}
