<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Text;
use App\Modules\Legacy\Support\V1Years;
use Illuminate\Support\Facades\DB;

/**
 * [13b B1, V1:schema subjects, teacher_assignments, student_subject_assignments, student_subjects] v1 subjects are global;
 * v2 subjects belong to a section. One v2 subject is made per section where a subject is used (a class in an assignment or a student row).
 * Lower secondary is never optional; igcse and a_level get an OPT proposal per subject that a person signs [V1:includes/homework.php homeworkElectiveStageKeys].
 */
class V1SubjectsStep
{
    private const ELECTIVE = ['igcse', 'a_level'];

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $setup = new TeachingSetup;
        $years = new V1Years($c->reader, $map, $setup->year);
        $classMap = $map->all('class');
        $db = $c->reader->connection();

        // Where each v1 subject is used: subject id => section code => true.
        $use = [];
        $unmapped = [];
        foreach ($db->table('teacher_assignments')->selectRaw('class_id, subject_id, academic_year')->groupBy('class_id', 'subject_id', 'academic_year')->get() as $g) {
            if ($years->inScope($g->academic_year)) {
                $this->mark($use, $unmapped, $setup, $classMap, (int) $g->class_id, (int) $g->subject_id);
            }
        }
        $rich = [];
        if ($c->reader->has('student_subject_assignments')) {
            foreach ($db->table('student_subject_assignments')->get(['student_id', 'subject_id', 'class_id']) as $g) {
                $this->mark($use, $unmapped, $setup, $classMap, (int) $g->class_id, (int) $g->subject_id);
                $rich[(int) $g->student_id][] = [(int) $g->subject_id, (int) $g->class_id];
            }
        }
        if ($c->reader->has('student_subjects')) {
            $classOf = $db->table('students')->pluck('class_id', 'id')->all();
            foreach ($db->table('student_subjects')->get(['student_id', 'subject_id']) as $g) {
                if (! isset($rich[(int) $g->student_id]) && isset($classOf[$g->student_id])) {
                    $this->mark($use, $unmapped, $setup, $classMap, (int) $classOf[$g->student_id], (int) $g->subject_id);
                }
            }
        }
        foreach ($unmapped as $cid => $_) {
            $r->count('subjects', 'CLASS_NOT_MAPPED', 1, "class:{$cid}");
        }

        $names = [];
        $codes = [];
        foreach ($c->reader->all('subjects', ['id', 'subject_code', 'subject_name']) as $s) {
            $names[(int) $s->id] = Text::clean($s->subject_name);
            $codes[(int) $s->id] = mb_substr(trim((string) $s->subject_code), 0, 20);
        }

        // One v2 subject per (section, name): v1 ids whose names match ignoring case and spacing share it.
        $plan = [];
        foreach ($names as $id => $name) {
            if (($use[$id] ?? []) === []) {
                $r->count('subjects', 'SKIP_UNUSED_SUBJECT', 1, "subject:{$id}");

                continue;
            }
            foreach (array_keys($use[$id]) as $section) {
                $k = $section.'|'.TeachingSetup::key($name);
                $plan[$k] ??= ['section' => $section, 'name' => $name, 'code' => $codes[$id] ?: null, 'ids' => []];
                $plan[$k]['ids'][] = $id;
            }
        }
        ksort($plan);

        $rows = array_merge($this->variantRows($plan), $this->optRows($c, $plan, $rich, $names, $setup, $classMap, $map, $c->reader->has('student_subjects')));
        $signed = ReviewFlow::run($c, 'v1-subjects-review.csv', $rows);
        if ($c->apply) {
            foreach ($rows as $row) {
                if ($row['kind'] === 'VARIANT' && ($signed["VARIANT|{$row['key']}"] ?? '') === '') {
                    $signed["VARIANT|{$row['key']}"] = 'keep';
                }
            }
            ReviewFile::requireDecisions($signed, $rows, 'VARIANT', ['keep']);
            ReviewFile::requireDecisions($signed, $rows, 'OPT', ['yes', 'no']);
        }

        $known = $map->all('subject');
        $create = [];
        $put = [];
        foreach ($plan as $key => $p) {
            $sectionId = $setup->sectionIds[$p['section']] ?? null;
            $existing = $sectionId !== null ? $setup->subject($sectionId, $p['name']) : null;
            $optKey = 'opt-'.str_replace('_', '-', $p['section']).'-'.TeachingSetup::slug($p['name']);
            $optional = in_array($p['section'], self::ELECTIVE, true) && ($signed["OPT|{$optKey}"] ?? '') === 'yes';
            $sum = IdMap::checksum([$p['section'], TeachingSetup::key($p['name'])]);
            $unchanged = true;
            foreach ($p['ids'] as $id) {
                $unchanged = $unchanged && (($known["s{$id}-{$p['section']}"]['checksum'] ?? null) === $sum);
            }
            if ($unchanged) {
                $r->count('subjects', 'SUBJECT_UNCHANGED');

                continue;
            }
            if ($existing !== null) {
                $r->count('subjects', 'SUBJECT_EXISTS', 1, "subject:{$p['ids'][0]}-{$p['section']}");
                if ($optional && ! $existing['is_optional']) {
                    $r->count('subjects', 'OPT_NOT_APPLIED_EXISTING', 1, "subject:{$p['ids'][0]}-{$p['section']}"); // a subject made earlier keeps its flag; change it in the app
                }
                foreach ($p['ids'] as $id) {
                    if (($known["s{$id}-{$p['section']}"]['checksum'] ?? null) !== $sum) {
                        $put[] = ['legacy_id' => "s{$id}-{$p['section']}", 'new_id' => $existing['id'], 'checksum' => $sum];
                    }
                }

                continue;
            }
            $r->count('subjects', 'SUBJECT_CREATE', 1, "subject:{$p['ids'][0]}-{$p['section']}");
            $r->count('create_by_section', $p['section']);
            $create[] = ['section_id' => $sectionId, 'name' => $p['name'], 'code' => $p['code'], 'optional' => $optional, 'ids' => $p['ids'], 'section' => $p['section'], 'sum' => $sum];
        }
        $r->line('expected after apply: '.count($create).' subject(s) created, '.count(array_filter($create, fn ($x) => $x['optional'])).' of them optional');

        if (! $c->apply) {
            return;
        }
        foreach (array_chunk($create, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $chunk, $known, &$put): void {
                $now = now();
                DB::table('subjects')->insert(array_map(fn ($x) => [
                    'section_id' => $x['section_id'], 'name' => $x['name'], 'code' => $x['code'], 'subject_type' => 'Academic',
                    'category' => null, 'is_optional' => $x['optional'], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
                $ids = DB::table('subjects')->whereIn('section_id', array_unique(array_column($chunk, 'section_id')))->get(['id', 'section_id', 'name'])
                    ->mapWithKeys(fn ($s) => [$s->section_id.'|'.TeachingSetup::key($s->name) => (int) $s->id])->all();
                foreach ($chunk as $x) {
                    $new = $ids[$x['section_id'].'|'.TeachingSetup::key($x['name'])] ?? throw new LegacyRefused('SUBJECT_ID_RESOLVE');
                    foreach ($x['ids'] as $id) {
                        if (($known["s{$id}-{$x['section']}"]['checksum'] ?? null) !== $x['sum']) {
                            $put[] = ['legacy_id' => "s{$id}-{$x['section']}", 'new_id' => $new, 'checksum' => $x['sum']];
                        }
                    }
                }
                AuditService::log($c->actor, 'legacy.subjects_imported', 'subject', 'chunk', null, ['count' => count($chunk), 'optional' => count(array_filter($chunk, fn ($x) => $x['optional']))]);
            });
        }
        $map->put('subject', $put);
    }

    /**
     * @param  array<int, array<string, true>>  $use
     * @param  array<int, true>  $unmapped
     * @param  array<int|string, array{new_id: int, checksum: ?string}>  $classMap
     */
    private function mark(array &$use, array &$unmapped, TeachingSetup $setup, array $classMap, int $class, int $subject): void
    {
        $v2 = $classMap[(string) $class]['new_id'] ?? null;
        $section = $v2 !== null ? $setup->sectionOf($v2) : null;
        if ($section === null) {
            $unmapped[$class] = true;

            return;
        }
        $use[$subject][$section] = true;
    }

    /**
     * Names in one section that look alike but are not the same name. They are never merged by guessing: the only decision is "keep".
     *
     * @param  array<string, array{section: string, name: string, code: ?string, ids: list<int>}>  $plan
     * @return list<array<string, string>>
     */
    private function variantRows(array $plan): array
    {
        $bySection = [];
        foreach ($plan as $p) {
            $bySection[$p['section']][] = $p['name'];
        }
        $rows = [];
        foreach ($bySection as $section => $list) {
            for ($i = 0; $i < count($list); $i++) {
                for ($j = $i + 1; $j < count($list); $j++) {
                    if ($this->alike($list[$i], $list[$j])) {
                        $pair = [TeachingSetup::slug($list[$i]), TeachingSetup::slug($list[$j])];
                        sort($pair);
                        $rows[] = ReviewFlow::row('VARIANT', 'variant-'.str_replace('_', '-', $section).'-'.$pair[0].'-'.$pair[1], 'keep separate', '', $list[$i].' | '.$list[$j], '', "section={$section}");
                    }
                }
            }
        }

        return $rows;
    }

    private function alike(string $a, string $b): bool
    {
        $a = (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($a));
        $b = (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($b));
        if ($a === $b || $a === '' || $b === '') {
            return false;
        }
        [$short, $long] = strlen($a) <= strlen($b) ? [$a, $b] : [$b, $a];

        return (strlen($short) >= 4 && str_starts_with($long, $short)) || (strlen($short) >= 5 && Text::editDistance($a, $b) <= 2);
    }

    /**
     * An OPT row per (section, subject) for igcse and a_level: optional when fewer students hold the subject than the section has.
     * The counts go in the flags (never names) and on the console.
     *
     * @param  array<string, array{section: string, name: string, code: ?string, ids: list<int>}>  $plan
     * @param  array<int, list<array{0: int, 1: int}>>  $rich
     * @param  array<int, string>  $names
     * @param  array<int|string, array{new_id: int, checksum: ?string}>  $classMap
     * @return list<array<string, string>>
     */
    private function optRows(ImportContext $c, array $plan, array $rich, array $names, TeachingSetup $setup, array $classMap, IdMap $map, bool $hasLegacy): array
    {
        $students = $map->all('student');
        $enrolled = DB::table('student_enrollments')->where('academic_year_id', $setup->year->id)->where('status', 'active')->pluck('class_id', 'student_id')->all();
        $population = [];
        foreach ($enrolled as $classId) {
            $section = $setup->sectionOf((int) $classId);
            $population[$section] = ($population[$section] ?? 0) + 1;
        }
        $holders = [];
        foreach ($rich as $v1Student => $list) {
            $sid = $students[(string) $v1Student]['new_id'] ?? null;
            if ($sid === null) {
                continue;
            }
            foreach ($list as [$subject, $class]) {
                $section = $setup->sectionOf((int) ($classMap[(string) $class]['new_id'] ?? 0));
                if ($section !== null && isset($names[$subject])) {
                    $holders[$section.'|'.TeachingSetup::key($names[$subject])][$sid] = true;
                }
            }
        }
        if ($hasLegacy) {
            foreach ($c->reader->all('student_subjects', ['student_id', 'subject_id'], 'student_id') as $x) {
                $sid = $students[(string) $x->student_id]['new_id'] ?? null;
                if ($sid === null || isset($rich[(int) $x->student_id]) || ! isset($names[(int) $x->subject_id])) {
                    continue; // [PLAN B5] legacy rows count only for a student with no rich rows
                }
                $section = $setup->sectionOf((int) ($enrolled[$sid] ?? 0));
                if ($section !== null) {
                    $holders[$section.'|'.TeachingSetup::key($names[(int) $x->subject_id])][$sid] = true;
                }
            }
        }
        $rows = [];
        $slugs = [];
        foreach ($plan as $p) {
            if (! in_array($p['section'], self::ELECTIVE, true)) {
                continue;
            }
            $key = 'opt-'.str_replace('_', '-', $p['section']).'-'.TeachingSetup::slug($p['name']);
            if (isset($slugs[$key])) {
                continue; // two names that differ only in punctuation share one key; the first decides
            }
            $slugs[$key] = true;
            $have = count($holders[$p['section'].'|'.TeachingSetup::key($p['name'])] ?? []);
            $pop = $population[$p['section']] ?? 0;
            $proposal = $have < $pop ? 'yes' : 'no';
            $rows[] = ReviewFlow::row('OPT', $key, $proposal, '', $p['name'], '', "section={$p['section']};holders={$have};population={$pop}");
            $c->report->line("OPT {$key} section={$p['section']} holders={$have} population={$pop} proposal={$proposal}");
        }

        return $rows;
    }
}
