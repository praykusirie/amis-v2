<?php

namespace App\Modules\Legacy\Steps;

use App\Models\User;
use App\Modules\Identity\Actions\AssignSectionAction;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\ProbeFormat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * [13b B5] A teacher's sections are the sections of the classes they teach or run, added to the sections they already have
 * (never removed). Admin, super admin, heads and deputies keep the sections they have: SKIP_LEADER. Runs for v1 and primary.
 */
class SectionsStep
{
    private const LEADER = '/^(admin|super_admin|head_.*|deputy_.*)$/';

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap($c->source);
        $setup = new TeachingSetup;
        $ids = [];
        foreach (array_merge($map->all('user'), $map->all('user_alias')) as $row) {
            $ids[(int) $row['new_id']] = true;
        }
        if ($c->source === 'primary' && $c->sheet !== null) {
            $emails = [];
            foreach ($c->sheet->rows('Staff') as $row) {
                $emails[ProbeFormat::key($row['SchoolEmail'] ?? '')] = true;
            }
            foreach (DB::table('users')->get(['id', 'email']) as $u) {
                if (isset($emails[ProbeFormat::key($u->email)])) {
                    $ids[(int) $u->id] = true;
                }
            }
        }
        $derived = [];
        foreach ([DB::table('teacher_assignments')->get(['user_id', 'class_id']), DB::table('class_staff')->get(['user_id', 'class_id'])] as $rows) {
            foreach ($rows as $x) {
                $section = $setup->classes[(int) $x->class_id]['section_id'] ?? null;
                if ($section !== null && isset($ids[(int) $x->user_id])) {
                    $derived[(int) $x->user_id][$section] = true;
                }
            }
        }
        $users = User::with(['sections', 'roles'])->whereIn('id', array_keys($ids))->orderBy('id')->get();
        $action = new AssignSectionAction;
        $changes = 0;
        foreach ($users as $user) {
            $ref = "user:{$user->id}";
            $have = $user->sections->pluck('id')->map(fn ($i) => (int) $i)->all();
            $want = array_keys($derived[$user->id] ?? []);
            if ($user->getRoleNames()->contains(fn ($name) => preg_match(self::LEADER, (string) $name) === 1)) {
                $r->count('sections', 'SKIP_LEADER', 1, $ref);

                continue;
            }
            $final = array_values(array_unique(array_merge($have, $want)));
            sort($final);
            if ($final === []) {
                $r->count('sections', 'NO_SECTION', 1, $ref);

                continue;
            }
            $sortedHave = $have;
            sort($sortedHave);
            if ($final === $sortedHave) {
                $r->count('sections', 'SECTIONS_UNCHANGED', 1, $ref);

                continue;
            }
            if ($c->apply) {
                try {
                    $action->execute($c->actor, $user, $final, 'legacy import: sections of the classes this teacher teaches');
                } catch (\InvalidArgumentException|AuthorizationException) {
                    $r->count('sections', 'SECTION_REFUSED', 1, $ref);

                    continue;
                }
            }
            $r->count('sections', 'SECTIONS_ADD', 1, $ref);
            $changes++;
        }
        $r->line("expected after apply: sections changed for {$changes} user(s)");
    }
}
