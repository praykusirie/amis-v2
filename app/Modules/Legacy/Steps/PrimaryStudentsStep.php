<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\StudentWriter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyDob;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * [PRIMARY:Migrationdata.js:557-600] The whole Students tab (every class) is checked, and every child gets
 * ADD, SKIP_EXISTS, HOLD_REVIEW or BLOCKED. A shared parent email is never a duplicate (siblings), only a note.
 * Inactive rows are not imported [USER Q8]. A child listed twice in the tab is merged [Migrationdata.js:509-527].
 */
class PrimaryStudentsStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $map = new IdMap('primary');
        $year = StudentWriter::currentYear();
        $classes = new ClassMapper;
        $known = $map->all('student');
        $mappedNew = array_flip(array_column($known, 'new_id'));

        $live = [];
        $byKey = [];
        $taken = [];
        foreach (DB::table('students')->get(['id', 'admission_number', 'first_name', 'last_name', 'date_of_birth']) as $s) {
            $taken[mb_strtolower($s->admission_number)] = $s->id;
            $key = Text::nameKey($s->first_name, $s->last_name);
            $live[] = ['key' => $key, 'tokens' => Text::tokens($s->first_name.' '.$s->last_name), 'dob' => $s->date_of_birth, 'tab' => isset($mappedNew[$s->id])];
            $byKey[$key] ??= count($live) - 1;
        }

        $ready = [];
        $considered = 0;
        $badData = 0;
        $emails = [];
        foreach ($sheet->rows('Students') as $row) {
            $adm = trim($row['AdmissionNo'] ?? '');
            $id = $adm !== '' ? $adm : 'row:'.$row['_row'];
            $first = Text::clean($row['FirstName'] ?? '');
            $last = Text::clean($row['LastName'] ?? '');
            if ($first === '' || $last === '') {
                $r->count('students', 'BLOCKED', 1, $id);

                continue;
            }
            if (strcasecmp(trim($row['Status'] ?? ''), 'Inactive') === 0) {
                $r->count('students', 'SKIP_INACTIVE', 1, $id);

                continue;
            }
            $considered++;
            $dob = LegacyDob::parse($row['DOB'] ?? '');
            $gender = match (strtoupper(trim($row['Gender'] ?? ''))) {
                'M', 'MALE' => 'M', 'F', 'FEMALE' => 'F', default => null,
            };
            $class = $classes->resolve($row['CurrentClass'] ?? '');
            $nat = Text::clean($row['Nationality'] ?? '');
            $sum = IdMap::checksum([$adm, $first, $last, $dob['iso'], $gender, $nat, $class?->id]);
            if ($adm !== '' && isset($known[$adm])) {
                $r->count('students', $known[$adm]['checksum'] === $sum ? 'STUDENT_UNCHANGED' : 'CHANGED_AT_SOURCE', 1, $id);

                continue;
            }
            $mail = strtolower(trim($row['ParentEmail'] ?? ''));
            if ($mail !== '') {
                $emails[$mail] = ($emails[$mail] ?? 0) + 1;
            }

            $key = Text::nameKey($first, $last);
            $tokens = Text::tokens("{$first} {$last}");
            if (isset($byKey[$key]) && $dob['iso'] !== null && $live[$byKey[$key]]['dob'] !== null && substr((string) $live[$byKey[$key]]['dob'], 0, 10) !== $dob['iso']) {
                $r->count('students', 'HOLD_REVIEW', 1, $id);
                $r->count('hold_reason', 'SAME_NAME_DIFFERENT_DOB');

                continue;
            }
            if (isset($byKey[$key])) {
                $r->count('students', $live[$byKey[$key]]['tab'] ? 'SKIP_DUPLICATE_ROW' : 'SKIP_EXISTS', 1, $id);

                continue;
            }
            if ($adm !== '' && isset($taken[mb_strtolower($adm)])) {
                $r->count('students', 'ADMISSION_CLASH', 1, $id);

                continue;
            }
            $why = null;
            foreach ($live as $other) {
                if (($why = Text::similar($key, $tokens, $dob['iso'], $other['key'], $other['tokens'], $other['dob'])) !== null) {
                    break;
                }
            }
            if ($why !== null) {
                $r->count('students', 'HOLD_REVIEW', 1, $id);
                $r->count('hold_reason', $why);

                continue;
            }
            $hold = match (true) {
                $adm === '' => 'NO_ADMISSION',
                $class === null => 'CLASS_UNMAPPED',
                mb_strlen($first) > 100 || mb_strlen($last) > 100 => 'NAME_TOO_LONG',
                mb_strlen($adm) > 50 || mb_strlen($nat) > 100 => 'ADMISSION_TOO_LONG',
                $dob['code'] !== null => $dob['code'],
                $gender === null => 'NO_GENDER',
                default => null,
            };
            if ($hold !== null) {
                $r->count('students', $hold, 1, $id);
                if (str_starts_with($hold, 'DOB') || $hold === 'NO_DOB' || $hold === 'NO_GENDER') {
                    $badData++;
                }

                continue;
            }
            $live[] = ['key' => $key, 'tokens' => $tokens, 'dob' => $dob['iso'], 'tab' => true];
            $byKey[$key] = count($live) - 1;
            $taken[mb_strtolower($adm)] = 0;
            $r->count('students', 'ADD', 1, $id);
            $ready[] = ['legacy_id' => $adm, 'checksum' => $sum, 'admission' => $adm, 'first' => $first, 'last' => $last, 'dob' => $dob['iso'],
                'gender' => $gender, 'nationality' => $nat, 'house' => null, 'class_id' => $class->id];
        }
        $r->count('students', 'SIBLING_SHARED_EMAIL_NOTE', count(array_filter($emails, fn ($n) => $n > 1)));
        $rate = $considered > 0 ? $badData / $considered : 0.0;
        $r->line(sprintf('primary students considered %d, skipped for missing DOB/gender %d (%.1f%%)', $considered, $badData, $rate * 100));
        if ($rate > V1StudentsStep::SKIP_RATE_LIMIT) {
            $r->count('students', 'STOP_ASK_SKIP_RATE');
            if ($c->apply) {
                throw new LegacyRefused('STOP_ASK_SKIP_RATE');
            }

            return;
        }
        if ($c->apply) {
            (new StudentWriter)->writeAll($c, $map, 'primary', $ready, $year);
        }
    }
}
