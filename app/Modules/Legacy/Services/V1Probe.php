<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\LegacyReader;
use App\Modules\Legacy\Support\ProbeFormat;
use App\Modules\Legacy\Support\Text;

/**
 * [13b probe] Read-only counts about the v1 teaching data, so the 13b mapping rests on facts.
 * It prints counts, labels from small sets, shapes and legacy ids. Never a name, an email or a mark.
 * Sources: [V1:schema teacher_assignments, homeroom_assignments, classes, subjects, student_subject_assignments, student_subjects].
 */
class V1Probe
{
    private const ELECTIVE = ['igcse', 'a_level'];

    private const ROLES = ['super_admin', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary', 'subject_teacher', 'form_teacher', 'admission_officer', 'accountant'];

    /** @var array<int, string> class id => stage key */
    private array $classStage = [];

    /** @var array<int, ?int> class id => classes.homeroom_teacher_id */
    private array $cache = [];

    /** @var array<string, array{id: int, current: bool}> */
    private array $years = [];

    /** @return list<string> */
    public function run(LegacyReader $r): array
    {
        $out = [];
        foreach (['classes', 'academic_stages', 'academic_years', 'users', 'teacher_assignments', 'homeroom_assignments', 'subjects', 'students', 'student_subject_assignments', 'student_subjects'] as $t) {
            if (! $r->has($t)) {
                $out[] = "table {$t}: MISSING";
            }
        }
        $map = new IdMap('v1');
        $this->load($r);
        $db = $r->connection();

        return array_merge(
            $out,
            $r->has('teacher_assignments') ? $this->years($r, $map) : [],
            $this->teachers($r, $map),
            $r->has('homeroom_assignments') ? $this->homeroom($r) : [],
            $r->has('subjects') && $r->has('teacher_assignments') ? $this->subjects($r) : [],
            $r->has('student_subject_assignments') && $r->has('student_subjects') && $r->has('students') ? $this->studentSubjects($r, $map) : [],
            ['(probe finished, nothing was written; db '.$db->getDatabaseName().' was only read)'],
        );
    }

    private function load(LegacyReader $r): void
    {
        $stages = $r->has('academic_stages') ? $r->connection()->table('academic_stages')->pluck('stage_key', 'id')->all() : [];
        if ($r->has('classes')) {
            foreach ($r->connection()->table('classes')->get(['id', 'stage_id', 'homeroom_teacher_id']) as $c) {
                $this->classStage[(int) $c->id] = (string) ($stages[$c->stage_id] ?? 'unknown');
                $this->cache[(int) $c->id] = $c->homeroom_teacher_id !== null ? (int) $c->homeroom_teacher_id : null;
            }
        }
        if ($r->has('academic_years')) {
            foreach ($r->connection()->table('academic_years')->get(['id', 'year_label', 'is_current']) as $y) {
                $this->years[ProbeFormat::key($y->year_label)] = ['id' => (int) $y->id, 'current' => (bool) $y->is_current];
            }
        }
    }

    /** NULL, EMPTY, ALL, or the lowercase label. */
    private function bucket(?string $label): string
    {
        $k = ProbeFormat::key($label);

        return $label === null ? 'NULL' : ($k === '' ? 'EMPTY' : ($k === 'all' ? 'ALL' : 'LABEL:'.$k));
    }

    /** Does a row with this year label belong to the set 13b would read (current year, NULL, ALL)? */
    private function inSuperset(string $bucket): bool
    {
        return in_array($bucket, ['NULL', 'ALL'], true) || (str_starts_with($bucket, 'LABEL:') && ($this->years[substr($bucket, 6)]['current'] ?? false));
    }

    /** @return list<string> */
    private function years(LegacyReader $r, IdMap $map): array
    {
        $buckets = [];
        $display = [];
        foreach ($r->connection()->table('teacher_assignments')->selectRaw('academic_year, COUNT(*) AS n')->groupBy('academic_year')->get() as $g) {
            $b = $this->bucket($g->academic_year);
            $buckets[$b] = ($buckets[$b] ?? 0) + (int) $g->n;
            $display[$b] ??= trim((string) $g->academic_year);
        }
        $labels = array_filter($buckets, fn ($n, $b) => str_starts_with((string) $b, 'LABEL:'), ARRAY_FILTER_USE_BOTH);
        $enum = count($labels) <= ProbeFormat::ENUM_LIMIT;
        $v2 = array_flip(array_map('intval', array_keys($map->all('academic_year'))));
        $out = ['== teacher_assignments by year label =='];
        $out[] = 'assignments.rows_total '.array_sum($buckets);
        foreach (['NULL', 'ALL', 'EMPTY'] as $b) {
            $out[] = "assignments.year_{$b} ".($buckets[$b] ?? 0);
        }
        $unresolvable = 0;
        $past = 0;
        ksort($labels);
        foreach ($labels as $b => $n) {
            $y = $this->years[substr($b, 6)] ?? null;
            $mapped = $y !== null && isset($v2[$y['id']]);
            $unresolvable += $mapped ? 0 : $n;
            $past += ($y !== null && ! $y['current']) ? $n : 0;
            $out[] = 'assignments.year_label '.ProbeFormat::token($display[$b], $enum)." rows {$n} v1_year=".($y ? 'yes' : 'no').' current='.($y && $y['current'] ? 'yes' : 'no').' v2_mapped='.($mapped ? 'yes' : 'no');
        }
        $out[] = "assignments.year_label_not_resolvable_rows {$unresolvable}";
        $out[] = "assignments.past_year_rows {$past}";
        $out[] = 'assignments.superset_rows (current label + NULL + ALL) '.array_sum(array_filter($buckets, fn ($n, $b) => $this->inSuperset((string) $b), ARRAY_FILTER_USE_BOTH));

        return $out;
    }

    /** @return list<string> */
    private function teachers(LegacyReader $r, IdMap $map): array
    {
        $db = $r->connection();
        $ta = $r->has('teacher_assignments') ? $db->table('teacher_assignments')->selectRaw('teacher_id, COUNT(*) AS n')->groupBy('teacher_id')->pluck('n', 'teacher_id')->all() : [];
        $hr = $r->has('homeroom_assignments') ? $db->table('homeroom_assignments')->selectRaw('teacher_id, COUNT(*) AS n')->groupBy('teacher_id')->pluck('n', 'teacher_id')->all() : [];
        $cache = array_count_values(array_filter($this->cache, fn ($t) => $t !== null));
        $users = [];
        if ($r->has('users')) {
            foreach ($db->table('users')->get(['id', 'full_name', 'email', 'role', 'is_active']) as $u) {
                $users[(int) $u->id] = $u;
            }
        }
        $known = array_flip(array_map('intval', array_keys($map->all('user'))));
        $surnames = [];
        foreach (array_keys($known) as $legacy) {
            if (isset($users[$legacy])) {
                $surnames[Text::surname((string) $users[$legacy]->full_name)][] = $legacy;
            }
        }
        $ids = array_values(array_unique(array_merge(array_keys($ta), array_keys($hr), array_keys($cache))));
        sort($ids);
        $out = ['== teachers referenced but not imported =='];
        $missing = 0;
        $rows = 0;
        $lines = [];
        foreach ($ids as $id) {
            if (isset($known[$id])) {
                continue;
            }
            $missing++;
            $rows += (int) ($ta[$id] ?? 0);
            $u = $users[$id] ?? null;
            $alias = $u ? count(array_diff($surnames[Text::surname((string) $u->full_name)] ?? [], [$id])) : 0;
            $role = $u && in_array($u->role, self::ROLES, true) ? $u->role : ($u ? 'other' : '-');
            $lines[] = "teacher_not_imported user:{$id} assignments=".(int) ($ta[$id] ?? 0).' homeroom_rows='.(int) ($hr[$id] ?? 0).' cache_pointers='.(int) ($cache[$id] ?? 0)
                .' in_v1_users='.($u ? 'yes' : 'no').' v1role='.$role.' active='.($u ? ($u->is_active ? 'yes' : 'no') : '-')
                .' email_ok='.($u && filter_var(strtolower(trim((string) $u->email)), FILTER_VALIDATE_EMAIL) ? 'yes' : 'no').' alias_candidates='.$alias;
        }
        $out[] = 'teachers.referenced '.count($ids);
        $out[] = "teachers.not_imported {$missing}";
        $out[] = "teachers.not_imported_assignment_rows {$rows}";
        $out[] = 'user_map_rows '.count($known).(count($known) === 0 ? ' WARNING staff step not run or empty: every teacher will look not imported' : '');
        foreach (array_slice($lines, 0, 80) as $l) {
            $out[] = $l;
        }
        if (count($lines) > 80) {
            $out[] = '(+'.(count($lines) - 80).' more teachers not shown)';
        }

        return $out;
    }

    /** @return list<string> */
    private function homeroom(LegacyReader $r): array
    {
        $rows = $r->connection()->table('homeroom_assignments')->get(['teacher_id', 'class_id']);
        $byClass = [];
        $byTeacher = [];
        foreach ($rows as $h) {
            $byClass[(int) $h->class_id][(int) $h->teacher_id] = true;
            $byTeacher[(int) $h->teacher_id][(int) $h->class_id] = true;
        }
        $many = fn (array $by) => array_keys(array_filter($by, fn ($v) => count($v) >= 2));
        $classesMany = $many($byClass);
        $teachersMany = $many($byTeacher);
        $without = array_values(array_diff(array_keys($this->classStage), array_keys($byClass)));
        $out = ['== homeroom =='];
        $out[] = 'homeroom.rows '.count($rows);
        $out[] = 'homeroom.classes_with_2plus_teachers '.count($classesMany).' class ids: '.ProbeFormat::ids($classesMany);
        $out[] = 'homeroom.teachers_with_2plus_classes '.count($teachersMany).' user ids: '.ProbeFormat::ids($teachersMany);
        $out[] = 'homeroom.classes_without_homeroom '.count($without).' class ids: '.ProbeFormat::ids($without);
        $out[] = 'homeroom.rows_for_unknown_class '.count(array_diff(array_keys($byClass), array_keys($this->classStage)));
        $kinds = ['cache_set_but_no_rows' => [], 'cache_null_but_one_row' => [], 'cache_differs_from_row' => [], 'cache_set_but_2plus_rows' => []];
        foreach ($this->cache as $cid => $cached) {
            $teachers = array_keys($byClass[$cid] ?? []);
            $kind = match (true) {
                $cached !== null && $teachers === [] => 'cache_set_but_no_rows',
                $cached === null && count($teachers) === 1 => 'cache_null_but_one_row',
                $cached !== null && count($teachers) === 1 && $teachers[0] !== $cached => 'cache_differs_from_row',
                $cached !== null && count($teachers) >= 2 => 'cache_set_but_2plus_rows',
                default => null,
            };
            if ($kind !== null) {
                $kinds[$kind][] = $cid;
            }
        }
        $out[] = 'homeroom.cache_vs_rows_disagree '.array_sum(array_map('count', $kinds));
        foreach ($kinds as $k => $ids) {
            $out[] = "homeroom.{$k} ".count($ids).' class ids: '.ProbeFormat::ids($ids);
        }

        return $out;
    }

    /** @return list<string> */
    private function subjects(LegacyReader $r): array
    {
        $db = $r->connection();
        $known = $db->table('subjects')->get(['id', 'subject_name'])->mapWithKeys(fn ($s) => [(int) $s->id => ProbeFormat::key($s->subject_name)])->all();
        $all = array_fill_keys(array_keys($known), []);
        $superset = $all;
        $orphans = [];
        $mark = function (int $subject, int $class, bool $inSuperset) use (&$all, &$superset, &$orphans, $known): void {
            if (! isset($known[$subject])) {
                $orphans[$subject] = true;

                return;
            }
            $stage = $this->classStage[$class] ?? 'unknown';
            $all[$subject][$stage] = true;
            if ($inSuperset) {
                $superset[$subject][$stage] = true;
            }
        };
        foreach ($db->table('teacher_assignments')->selectRaw('class_id, subject_id, academic_year')->groupBy('class_id', 'subject_id', 'academic_year')->get() as $g) {
            $mark((int) $g->subject_id, (int) $g->class_id, $this->inSuperset($this->bucket($g->academic_year)));
        }
        if ($r->has('student_subject_assignments')) {
            foreach ($db->table('student_subject_assignments')->selectRaw('class_id, subject_id')->groupBy('class_id', 'subject_id')->get() as $g) {
                $mark((int) $g->subject_id, (int) $g->class_id, true);
            }
        }
        $out = ['== subjects =='];
        $out[] = 'subjects.total '.count($known);
        $out[] = 'subjects.name_duplicates_ignoring_case '.count(array_filter(array_count_values($known), fn ($n) => $n > 1));
        $out[] = 'subjects.referenced_but_not_in_subjects_table '.count($orphans);
        foreach (['all rows' => $all, 'current year + NULL + ALL + student rows' => $superset] as $label => $sets) {
            $out[] = "-- sections per subject ({$label})";
            $hist = array_count_values(array_map('count', $sets));
            ksort($hist);
            foreach ($hist as $k => $n) {
                $out[] = "subjects.with_{$k}_sections {$n}";
            }
            $perStage = [];
            foreach ($sets as $stages) {
                foreach (array_keys($stages) as $s) {
                    $perStage[$s] = ($perStage[$s] ?? 0) + 1;
                }
            }
            ksort($perStage);
            foreach ($perStage as $s => $n) {
                $out[] = "subjects.in_section {$s} {$n}";
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function studentSubjects(LegacyReader $r, IdMap $map): array
    {
        $db = $r->connection();
        $class = $db->table('students')->pluck('class_id', 'id')->map(fn ($c) => (int) $c)->all();
        $imported = $map->all('student');
        $rich = $db->table('student_subject_assignments')->get(['student_id', 'class_id']);
        $legacy = $db->table('student_subjects')->get(['student_id']);
        $richStudents = [];
        $stale = $missing = $nonElective = 0;
        $perStage = [];
        foreach ($rich as $x) {
            $sid = (int) $x->student_id;
            $richStudents[$sid] = true;
            $stage = $this->classStage[(int) $x->class_id] ?? 'unknown';
            $perStage[$stage] = ($perStage[$stage] ?? 0) + 1;
            $nonElective += in_array($stage, self::ELECTIVE, true) ? 0 : 1;
            if (! isset($class[$sid])) {
                $missing++;
            } elseif ($class[$sid] !== (int) $x->class_id) {
                $stale++;
            }
        }
        $legacyStudents = [];
        $legacyNonElective = 0;
        foreach ($legacy as $x) {
            $sid = (int) $x->student_id;
            $legacyStudents[$sid] = true;
            $legacyNonElective += in_array($this->classStage[$class[$sid] ?? 0] ?? 'unknown', self::ELECTIVE, true) ? 0 : 1;
        }
        $legacyOnly = array_diff_key($legacyStudents, $richStudents);
        $notImported = fn (array $set) => count(array_filter(array_keys($set), fn ($s) => ! isset($imported[(string) $s])));
        $out = ['== student optional subjects =='];
        $out[] = 'optional.rich_rows '.count($rich).' students '.count($richStudents);
        $out[] = 'optional.legacy_rows '.count($legacy).' students '.count($legacyStudents);
        $out[] = 'optional.students_with_both '.count(array_intersect_key($richStudents, $legacyStudents));
        $out[] = 'optional.students_legacy_only '.count($legacyOnly);
        ksort($perStage);
        foreach ($perStage as $s => $n) {
            $out[] = "optional.rich_rows_in_stage {$s} {$n}";
        }
        $out[] = "optional.rich_rows_in_non_elective_class {$nonElective}";
        $out[] = "optional.rich_rows_stale_class (class differs from the student's current class) {$stale}";
        $out[] = "optional.rich_rows_student_missing_in_v1 {$missing}";
        $out[] = "optional.legacy_rows_for_student_in_non_elective_class {$legacyNonElective}";
        $out[] = 'optional.rich_students_not_imported '.$notImported($richStudents);
        $out[] = 'optional.legacy_only_students_not_imported '.$notImported($legacyOnly);

        return $out;
    }
}
