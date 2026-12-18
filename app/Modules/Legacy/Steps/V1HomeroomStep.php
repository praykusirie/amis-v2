<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\ClassStaffBook;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;

/**
 * [13b B3, V1:includes/teacher_access.php] homeroom_assignments is the truth; classes.homeroom_teacher_id is only a cache.
 * v1 secondary has no assistants, so this step never creates one. A class with two homeroom teachers is decided in an HCONF row:
 * the legacy teacher id to keep, or none; the other gets no class_staff row (their teaching assignments still import).
 */
class V1HomeroomStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $setup = new TeachingSetup;
        $classMap = $map->all('class');
        $users = $map->all('user');
        $aliases = $map->all('user_alias');
        $cache = [];
        foreach ($c->reader->all('classes', ['id', 'homeroom_teacher_id']) as $x) {
            $cache[(int) $x->id] = $x->homeroom_teacher_id === null ? null : (int) $x->homeroom_teacher_id;
        }
        /** @var array<int, list<int>> $byClass legacy class => legacy teacher ids */
        $byClass = [];
        foreach ($c->reader->all('homeroom_assignments', ['teacher_id', 'class_id'], 'class_id') as $x) {
            $byClass[(int) $x->class_id][] = (int) $x->teacher_id;
        }
        ksort($byClass);
        $resolve = fn (int $t): ?int => $users[(string) $t]['new_id'] ?? $aliases[(string) $t]['new_id'] ?? null;

        $conflicts = [];
        $rows = [];
        foreach ($byClass as $class => $teachers) {
            $teachers = array_values(array_unique($teachers));
            $resolved = [];
            foreach ($teachers as $t) {
                $u = $resolve($t);
                if ($u === null) {
                    $r->count('class_staff', 'TEACHER_NOT_IMPORTED', 1, "user:{$t}");
                } else {
                    $resolved[$u][] = $t;
                }
            }
            if (count($resolved) > 1) {
                sort($teachers);
                $conflicts[$class] = $resolved;
                $rows[] = ReviewFlow::row('HCONF', "hconf-c{$class}", 'candidates '.implode(' ', $teachers).': decide the legacy teacher id to keep, or none', (string) $class, '', '', 'candidates='.implode(',', $teachers));
            }
        }
        $signed = ReviewFlow::run($c, 'v1-homeroom-review.csv', $rows);
        $valid = ['none'];
        foreach ($conflicts as $res) {
            foreach ($res as $ids) {
                array_push($valid, ...array_map('strval', $ids));
            }
        }
        if ($c->apply) {
            ReviewFile::requireDecisions($signed, $rows, 'HCONF', array_values(array_unique($valid)));
        }

        $book = new ClassStaffBook($map);
        foreach ($byClass as $class => $teachers) {
            $ref = "class:{$class}";
            $v2Class = $classMap[(string) $class]['new_id'] ?? null;
            if ($v2Class === null) {
                $r->count('class_staff', 'CLASS_NOT_MAPPED', 1, $ref);

                continue;
            }
            $keep = null;
            if (isset($conflicts[$class])) {
                $r->count('class_staff', 'HOMEROOM_CONFLICT', 1, $ref);
                $decision = $signed["HCONF|hconf-c{$class}"] ?? '';
                if (! $c->apply || $decision === '' || $decision === 'none') {
                    $r->count('class_staff', $c->apply ? 'HOMEROOM_NONE_BY_DECISION' : 'HOMEROOM_HELD_FOR_DECISION', 1, $ref);

                    continue;
                }
                $keep = null;
                foreach ($conflicts[$class] as $user => $ids) {
                    if (in_array((int) $decision, $ids, true)) {
                        $keep = $user;
                    }
                }
                if ($keep === null) {
                    throw new LegacyRefused("SIGNOFF_BAD_DECISION HCONF {$class}");
                }
                $teacher = (int) $decision;
            } else {
                if (count($teachers) > 1 && count(array_filter($teachers, fn ($t) => $resolve($t) === null)) > 0) {
                    $r->count('class_staff', 'HOMEROOM_PARTNER_NOT_IMPORTED', 1, $ref); // two homeroom rows, one teacher not imported: not decided here

                    continue;
                }
                $teacher = null;
                $keep = null;
                foreach ($teachers as $t) {
                    if ($resolve($t) !== null) {
                        $teacher = $t;
                        $keep = $resolve($t);
                    }
                }
                if ($keep === null) {
                    continue;
                }
                $cached = $cache[$class] ?? null;
                if ($cached === null) {
                    $r->count('class_staff', 'HOMEROOM_MISMATCH', 1, $ref);
                } elseif ($resolve($cached) !== $keep) {
                    $r->count('class_staff', 'HOMEROOM_MISMATCH_HELD', 1, $ref);

                    continue;
                }
            }
            if (! $setup->isStaff($keep)) {
                $r->count('class_staff', 'TEACHER_NOT_STAFF', 1, $ref);

                continue;
            }
            $book->offer($r, "h{$class}-{$teacher}", $ref, $keep, $v2Class, 'homeroom');
        }
        foreach ($cache as $class => $t) {
            if (! isset($byClass[$class]) && isset($classMap[(string) $class])) {
                $r->count('class_staff', $t === null ? 'CLASS_NO_HOMEROOM' : 'HOMEROOM_MISMATCH_HELD', 1, "class:{$class}");
            }
        }
        $r->line($book->expected());
        if ($c->apply) {
            $book->write($c);
        }
    }
}
