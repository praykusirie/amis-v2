<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\AssignmentBook;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ProbeFormat;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Text;
use App\Modules\Legacy\Support\V1Years;
use Illuminate\Support\Facades\DB;

/**
 * [13b B2, V1:schema teacher_assignments(teacher_id, class_id, subject_id, academic_year NULL)]
 * Only the current year is imported. NULL and 'ALL' mean "every year" in v1 [V1:includes/teacher_access.php], so they come in
 * only through a signed YEARALL row; a label that is neither a known year nor NULL or ALL stops the step; past years are skipped.
 * A teacher that was not imported is moved only through a signed ALIAS row (same email, or the one imported account with the same surname).
 */
class V1AssignmentsStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $setup = new TeachingSetup;
        $years = new V1Years($c->reader, $map, $setup->year);
        $classMap = $map->all('class');
        $subjectMap = $map->all('subject');
        $users = $map->all('user');
        $aliases = $map->all('user_alias');
        $rows = $c->reader->all('teacher_assignments', ['id', 'teacher_id', 'class_id', 'subject_id', 'academic_year']);

        $labels = [];
        $unknown = [];
        $scope = [];
        foreach ($rows as $x) {
            $kind = $years->kind($x->academic_year);
            $label = $x->academic_year === null ? 'NULL' : (trim((string) $x->academic_year) === '' ? 'EMPTY' : (string) $x->academic_year);
            $labels[$label] = ($labels[$label] ?? 0) + 1;
            if ($kind === 'UNKNOWN') {
                $unknown[$label] = ($unknown[$label] ?? 0) + 1;
            } elseif ($kind === 'PAST') {
                $r->count('assignments', 'SKIP_PAST_YEAR', 1, "assignment:{$x->id}");
            } else {
                $scope[] = [(int) $x->id, (int) $x->teacher_id, (int) $x->class_id, (int) $x->subject_id, $kind];
            }
        }
        foreach (ProbeFormat::histogram('year_label', $labels) as $line) {
            $r->line($line);
        }
        if ($unknown !== []) {
            $r->count('assignments', 'ASSIGNMENT_YEAR_UNKNOWN', array_sum($unknown));
            throw new LegacyRefused('ASSIGNMENT_YEAR_UNKNOWN '.array_sum($unknown).' (no year label is guessed: tell me what these mean)');
        }

        [$planRows, $proposals] = $this->plan($c, $scope, $users, $aliases);
        $signed = ReviewFlow::run($c, 'v1-assignments-review.csv', $planRows);
        if ($c->apply) {
            ReviewFile::requireDecisions($signed, $planRows, 'YEARALL', ['yes', 'no']);
            ReviewFile::requireDecisions($signed, $planRows, 'ALIAS', ['yes', 'no']);
            $put = [];
            foreach ($proposals as $teacher => $target) {
                if (($signed["ALIAS|{$target['key']}"] ?? '') === 'yes') {
                    $already = ($aliases[(string) $teacher]['new_id'] ?? null) === $target['user_id'];
                    $aliases[(string) $teacher] = ['new_id' => $target['user_id'], 'checksum' => null];
                    if ($already) {
                        continue;
                    }
                    $put[] = ['legacy_id' => $teacher, 'new_id' => $target['user_id'], 'checksum' => IdMap::checksum(['alias_of' => $target['user_id']])];
                } elseif (($signed["ALIAS|{$target['key']}"] ?? '') === 'no') {
                    unset($aliases[(string) $teacher]); // a no signed now wins over a yes recorded by an earlier run, for this run
                }
            }
            if ($put !== []) {
                $map->put('user_alias', $put);
            }
        }
        $yearAll = fn (string $kind) => ! $c->apply || ($signed['YEARALL|yearall-'.strtolower($kind)] ?? '') === 'yes';

        $book = new AssignmentBook($map, $setup->year->id);
        $missing = [];
        foreach ($scope as [$id, $teacher, $class, $subject, $kind]) {
            $ref = "assignment:{$id}";
            if (in_array($kind, ['NULL', 'ALL'], true) && ! $yearAll($kind)) {
                $r->count('assignments', 'ASSIGNMENT_YEAR_NOT_SIGNED', 1, $ref);

                continue;
            }
            $user = $users[(string) $teacher]['new_id'] ?? $aliases[(string) $teacher]['new_id'] ?? null;
            if ($user === null) {
                $missing[$teacher] = ($missing[$teacher] ?? 0) + 1;
                $r->count('assignments', 'TEACHER_NOT_IMPORTED', 1, "user:{$teacher}");

                continue;
            }
            $v2Class = $classMap[(string) $class]['new_id'] ?? null;
            if ($v2Class === null) {
                $r->count('assignments', 'CLASS_NOT_MAPPED', 1, "class:{$class}");

                continue;
            }
            $section = $setup->sectionOf($v2Class);
            $v2Subject = $subjectMap["s{$subject}-{$section}"]['new_id'] ?? null;
            if ($v2Subject === null) {
                $r->count('assignments', 'SUBJECT_NOT_IMPORTED', 1, "subject:{$subject}");

                continue;
            }
            if (! $setup->isStaff($user)) {
                $r->count('assignments', 'TEACHER_NOT_STAFF', 1, $ref);

                continue;
            }
            $book->offer($r, (string) $id, $ref, $user, $v2Class, $v2Subject);
        }
        foreach ($missing as $teacher => $n) {
            $r->line("teacher user:{$teacher} not imported, {$n} assignment row(s) affected");
        }
        $r->line($book->expected($setup->year->year_label).($c->apply ? '' : ' (a dry run counts the YEARALL rows as signed yes and the ALIAS rows as not moved)'));
        if ($c->apply) {
            $book->write($c);
        }
    }

    /**
     * The rows a person signs: one YEARALL row per NULL or ALL label in use, and one ALIAS row per teacher that was not imported
     * and has a single possible account. They depend on the source and on the staff step only, so a signed file stays valid on a rerun.
     *
     * @param  list<array{0: int, 1: int, 2: int, 3: int, 4: string}>  $scope
     * @param  array<int|string, array{new_id: int, checksum: ?string}>  $users
     * @param  array<int|string, array{new_id: int, checksum: ?string}>  $aliases
     * @return array{0: list<array<string, string>>, 1: array<int, array{key: string, user_id: int}>}
     */
    private function plan(ImportContext $c, array $scope, array $users, array $aliases): array
    {
        $rows = [];
        $kinds = [];
        $teachers = [];
        foreach ($scope as [, $teacher, , , $kind]) {
            if (in_array($kind, ['NULL', 'ALL'], true)) {
                $kinds[$kind] = ($kinds[$kind] ?? 0) + 1;
            }
            if (! isset($users[(string) $teacher])) {
                $teachers[$teacher] = true;
            }
        }
        ksort($kinds);
        foreach ($kinds as $kind => $n) {
            $rows[] = ReviewFlow::row('YEARALL', 'yearall-'.strtolower($kind), 'rows with year '.$kind.' count as the current year', '', '', '', "rows={$n}");
        }
        $proposals = [];
        if ($teachers !== []) {
            $v1 = $c->reader->all('users', ['id', 'full_name', 'email'])->keyBy('id');
            $v2 = DB::table('users')->get(['id', 'name', 'email'])->keyBy(fn ($u) => strtolower(trim($u->email)));
            $v2ById = DB::table('users')->get(['id', 'name', 'email'])->keyBy('id');
            $bySurname = [];
            foreach ($users as $legacy => $m) {
                $name = $v1->get((int) $legacy)->full_name ?? '';
                if (Text::surname($name) !== '') {
                    $bySurname[Text::surname($name)][$m['new_id']] = true;
                }
            }
            ksort($teachers);
            foreach (array_keys($teachers) as $teacher) {
                $u = $v1->get($teacher);
                if ($u === null) {
                    continue; // not even in v1 users: nothing to propose, it is reported as TEACHER_NOT_IMPORTED
                }
                $email = strtolower(trim((string) $u->email));
                $byEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? $v2->get($email) : null;
                $match = 'email';
                $target = $byEmail?->id;
                if ($target === null) {
                    $match = 'surname';
                    $cands = array_keys($bySurname[Text::surname((string) $u->full_name)] ?? []);
                    if (count($cands) > 1) {
                        $c->report->count('assignments', 'ALIAS_AMBIGUOUS', 1, "user:{$teacher}");
                    }
                    $target = count($cands) === 1 ? $cands[0] : null;
                }
                if ($target === null) {
                    continue;
                }
                $to = $v2ById->get($target);
                $key = "alias-u{$teacher}-u{$target}";
                $rows[] = ReviewFlow::row('ALIAS', $key, "move the rows of v1 user {$teacher} to v2 user {$target} (same {$match})", (string) $teacher, Text::clean((string) $u->full_name).' | '.$to->name, $email.' | '.$to->email, "match={$match}");
                $proposals[$teacher] = ['key' => $key, 'user_id' => (int) $target];
            }
        }

        return [$rows, $proposals];
    }
}
