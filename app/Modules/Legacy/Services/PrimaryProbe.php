<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Legacy\Support\ProbeFormat;
use App\Modules\Legacy\Support\Text;
use App\Modules\Legacy\Support\XlsxTabs;
use Illuminate\Support\Facades\DB;

/**
 * [13b probe] Read-only counts about the primary workbook's teaching tabs.
 * Sources: [PRIMARY:src/01_Core.js COL.STAFF, COL.CLASSES, COL.SUBJECTS, COL.STAFF_SUBJECTS; assistantfieldmigration.js].
 * Emails, subject names and class cells are never printed: only counts and shapes.
 */
class PrimaryProbe
{
    /** Names the seeder creates as CPA subjects. */
    private const CPA_NAMES = ['music', 'art', 'pe'];

    /** [USER B1] "ICT" in old primary data means Computing. */
    private const ALIAS = ['ict' => 'computing'];

    /** Characters that may separate several classes in one cell. */
    private const MULTI = '/[,;\/&+]|\band\b/iu';

    /** @return list<string> */
    public function run(XlsxTabs $sheet, ClassMapper $classes): array
    {
        $staffEmails = [];
        foreach ($sheet->rows('Staff') as $row) {
            $staffEmails[ProbeFormat::key($row['SchoolEmail'] ?? '')] = $row;
        }
        unset($staffEmails['']);

        return array_merge(
            ['tabs: '.implode(',', array_filter(array_keys(XlsxTabs::EXPECTED), fn ($t) => $sheet->has($t))).' missing: '.implode(',', array_filter(array_keys(XlsxTabs::EXPECTED), fn ($t) => ! $sheet->has($t)))],
            $this->subjects($sheet),
            $this->staffSubjects($sheet, $classes, $staffEmails),
            $this->homeroom($sheet, $classes, $staffEmails),
            $this->config($sheet),
            ['(probe finished, nothing was written)'],
        );
    }

    /** @return array<string, true> lowercase name => true, of the primary subjects already in v2 */
    private function seeded(): array
    {
        $names = DB::table('subjects')->join('sections', 'sections.id', '=', 'subjects.section_id')->where('sections.code', 'primary')->pluck('subjects.name');

        return array_fill_keys($names->map(fn ($n) => ProbeFormat::key($n))->all(), true);
    }

    private function nameShape(string $name): string
    {
        return $name === '' ? 'empty' : 'shape:'.Text::shape($name);
    }

    /** @return list<string> */
    private function subjects(XlsxTabs $sheet): array
    {
        $rows = $sheet->rows('Subjects');
        $seeded = $this->seeded();
        $out = ['== Subjects tab =='];
        $out[] = 'subjects.rows '.count($rows);
        $out[] = 'subjects.header_Category '.(in_array('Category', $sheet->headers('Subjects'), true) ? 'yes' : 'no');
        $out[] = 'v2.primary_subjects_seeded '.count($seeded).' music='.(isset($seeded['music']) ? 'yes' : 'no').' art='.(isset($seeded['art']) ? 'yes' : 'no').' pe='.(isset($seeded['pe']) ? 'yes' : 'no');

        $tracks = $types = $cats = [];
        $pairs = [];
        $notSeeded = [];
        $wrongCpa = 0;
        $seen = [];
        $dupes = 0;
        foreach ($rows as $row) {
            $track = trim($row['Track'] ?? '');
            $type = trim($row['SubjectType'] ?? '');
            $active = strtoupper(trim($row['IsActive'] ?? '')) === 'TRUE' ? 'TRUE' : (trim($row['IsActive'] ?? '') === '' ? 'EMPTY' : 'other');
            $tracks[$track] = ($tracks[$track] ?? 0) + 1;
            $types[$type] = ($types[$type] ?? 0) + 1;
            if (trim($row['Category'] ?? '') !== '') {
                $cats[trim($row['Category'])] = ($cats[trim($row['Category'])] ?? 0) + 1;
            }
            $pairs["{$track}\0{$type}\0{$active}"] = ($pairs["{$track}\0{$type}\0{$active}"] ?? 0) + 1;
            $name = ProbeFormat::key($row['SubjectName'] ?? '');
            $name = self::ALIAS[$name] ?? $name;
            $dupes += isset($seen[$name]) && $name !== '' ? 1 : 0;
            $seen[$name] = true;
            if (in_array($name, self::CPA_NAMES, true) && strcasecmp($type, 'CPA') !== 0) {
                $wrongCpa++;
            }
            if ($name === '' || ! isset($seeded[$name])) {
                $shape = $this->nameShape($name === '' ? '' : Text::clean($row['SubjectName'] ?? ''));
                $notSeeded[$shape] = ($notSeeded[$shape] ?? 0) + 1;
            }
        }
        $tEnum = count($tracks) <= ProbeFormat::ENUM_LIMIT;
        $yEnum = count($types) <= ProbeFormat::ENUM_LIMIT;
        ksort($pairs);
        foreach ($pairs as $k => $n) {
            [$t, $y, $a] = explode("\0", $k);
            $out[] = 'subjects.pair Track='.($t === '' ? 'empty' : ProbeFormat::token($t, $tEnum)).' SubjectType='.($y === '' ? 'empty' : ProbeFormat::token($y, $yEnum))." IsActive={$a} rows {$n}";
        }
        array_push($out, ...ProbeFormat::histogram('subjects.category', $cats));
        $out[] = 'subjects.names_not_matching_a_seeded_subject (ICT counts as Computing) '.array_sum($notSeeded);
        foreach ($notSeeded as $s => $n) {
            $out[] = "subjects.not_seeded {$s} {$n}";
        }
        $out[] = "subjects.duplicate_names_in_tab {$dupes}";
        $out[] = "subjects.cpa_named_with_non_CPA_type (the step would stop) {$wrongCpa}";

        return $out;
    }

    /**
     * @param  array<string, array<string, string>>  $staffEmails
     * @return list<string>
     */
    private function staffSubjects(XlsxTabs $sheet, ClassMapper $classes, array $staffEmails): array
    {
        $rows = $sheet->rows('Staff_Subjects');
        $seeded = $this->seeded();
        $emails = [];
        $notInStaff = [];
        $rowsNotInStaff = $emptyEmail = $badEmail = $multi = $empty = $unresolved = 0;
        $shapes = [];
        $subjectsUnknown = [];
        foreach ($rows as $row) {
            $e = ProbeFormat::key($row['TeacherEmail'] ?? '');
            if ($e === '') {
                $emptyEmail++;
            } else {
                $emails[$e] = true;
                $badEmail += filter_var($e, FILTER_VALIDATE_EMAIL) ? 0 : 1;
                if (! isset($staffEmails[$e])) {
                    $notInStaff[$e] = true;
                    $rowsNotInStaff++;
                }
            }
            $cell = Text::clean($row['ClassName'] ?? '');
            if ($cell === '') {
                $empty++;
            } elseif (preg_match(self::MULTI, $cell) === 1) {
                $multi++;
            } elseif ($classes->resolve($cell) === null) {
                $unresolved++;
                $shapes[Text::shape($cell)] = ($shapes[Text::shape($cell)] ?? 0) + 1;
            }
            $s = ProbeFormat::key($row['SubjectName'] ?? '');
            $s = self::ALIAS[$s] ?? $s;
            if ($s === '' || ! isset($seeded[$s])) {
                $sh = $this->nameShape($s === '' ? '' : Text::clean($row['SubjectName'] ?? ''));
                $subjectsUnknown[$sh] = ($subjectsUnknown[$sh] ?? 0) + 1;
            }
        }
        $out = ['== Staff_Subjects tab =='];
        $out[] = 'staff_subjects.rows '.count($rows).' distinct_teacher_emails '.count($emails);
        $out[] = "staff_subjects.rows_with_empty_email {$emptyEmail}  rows_with_invalid_email {$badEmail}";
        $out[] = 'staff_subjects.teacher_emails_not_in_Staff_tab distinct '.count($notInStaff)." rows {$rowsNotInStaff}";
        $out[] = "staff_subjects.ClassName empty {$empty}  with_separator_or_several_classes {$multi}  not_resolving_to_a_v2_class {$unresolved}  (v2 classes known: ".DB::table('classes')->count().')';
        foreach ($shapes as $s => $n) {
            $out[] = "staff_subjects.ClassName_unresolved_shape {$s} {$n}";
        }
        $out[] = 'staff_subjects.rows_whose_subject_matches_no_seeded_subject '.array_sum($subjectsUnknown);
        foreach ($subjectsUnknown as $s => $n) {
            $out[] = "staff_subjects.subject_not_seeded_shape {$s} {$n}";
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, string>>  $staffEmails
     * @return list<string>
     */
    private function homeroom(XlsxTabs $sheet, ClassMapper $classes, array $staffEmails): array
    {
        $hrByClass = [];
        $hrFilled = $hrBad = $asFilled = $asBad = $asMulti = $flagMismatch = 0;
        foreach ($staffEmails as $row) {
            $hr = Text::clean($row['HomeroomClass'] ?? '');
            $as = Text::clean($row['AssistantClass'] ?? '');
            $isHomeroomFlag = in_array(strtoupper(trim($row['IsHomeroom'] ?? '')), ['TRUE', '1', 'YES'], true);
            if ($hr !== '') {
                $hrFilled++;
                if (preg_match(self::MULTI, $hr) === 1 || $classes->resolve($hr) === null) {
                    $hrBad++;
                } else {
                    $hrByClass[ClassMapper::key($hr)][] = true;
                }
            }
            $flagMismatch += $isHomeroomFlag !== ($hr !== '') ? 1 : 0;
            if ($as !== '') {
                $asFilled++;
                if (preg_match(self::MULTI, $as) === 1) {
                    $asMulti++;
                } elseif ($classes->resolve($as) === null) {
                    $asBad++;
                }
            }
        }
        $classRows = $sheet->rows('Classes');
        $noHomeroom = [];
        $emailNotInStaff = $disagree = $filled = 0;
        foreach ($classRows as $row) {
            $name = Text::clean($row['ClassName'] ?? '');
            $mail = ProbeFormat::key($row['HomeroomEmail'] ?? '');
            if ($mail === '') {
                $noHomeroom[] = $name;

                continue;
            }
            $filled++;
            if (! isset($staffEmails[$mail])) {
                $emailNotInStaff++;

                continue;
            }
            $disagree += ClassMapper::key(Text::clean($staffEmails[$mail]['HomeroomClass'] ?? '')) === ClassMapper::key($name) ? 0 : 1;
        }
        $out = ['== homeroom and assistants =='];
        $out[] = 'staff.rows '.count($staffEmails);
        $out[] = "staff.HomeroomClass filled {$hrFilled}  not_resolving_or_several {$hrBad}  IsHomeroom_flag_disagrees_with_HomeroomClass {$flagMismatch}";
        $out[] = 'staff.classes_with_2plus_HomeroomClass_staff '.count(array_filter($hrByClass, fn ($v) => count($v) >= 2));
        $out[] = "staff.AssistantClass filled {$asFilled}  not_resolving {$asBad}  with_separator_or_several_classes {$asMulti}";
        $out[] = 'classes.rows '.count($classRows)." HomeroomEmail filled {$filled}  email_not_in_Staff {$emailNotInStaff}  Staff_HomeroomClass_differs {$disagree}";
        $out[] = 'classes.without_HomeroomEmail '.count($noHomeroom).' (class names): '.implode(', ', array_slice(array_map(fn ($n) => preg_match('/^[A-Za-z0-9 \-]{1,20}$/', $n) === 1 ? $n : 'shape:'.Text::shape($n), $noHomeroom), 0, 40));

        return $out;
    }

    /** @return list<string> key names only, never the values */
    private function config(XlsxTabs $sheet): array
    {
        $keys = [];
        foreach ($sheet->rows('Config') as $row) {
            $keys[trim($row['Key'] ?? '')] = 1;
        }
        $enum = count($keys) <= 30;

        return ['== Config key names (values are not printed) ==', 'config.keys '.implode(', ', array_map(fn ($k) => $enum && preg_match('/^[A-Za-z0-9_ \-]{1,30}$/', $k) === 1 ? $k : 'shape:'.Text::shape($k), array_keys($keys)))];
    }
}
