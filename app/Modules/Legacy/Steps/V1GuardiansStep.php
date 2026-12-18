<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\GuardianImporter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;

/**
 * [V1:schema parent_accounts + parent_student_relations, tbl_guardians + tbl_students, students.parent_1_*] [USER Q9]
 * All three sources, in that order, through one matcher. Guardians only: no parent logins.
 */
class V1GuardiansStep
{
    public function run(ImportContext $c): void
    {
        $map = new IdMap('v1');
        $cands = [];
        $imported = $map->all('student');
        $sid = fn ($legacy) => $imported[(string) $legacy]['new_id'] ?? null;

        if ($c->reader->has('parent_accounts')) {
            $accounts = $c->reader->all('parent_accounts', ['id', 'full_name', 'email', 'phone', 'whatsapp', 'address'])->keyBy('id');
            foreach ($c->reader->all('parent_student_relations', ['id', 'parent_id', 'student_id', 'relation', 'is_primary']) as $rel) {
                $a = $accounts->get($rel->parent_id);
                if ($a === null || ($student = $sid($rel->student_id)) === null) {
                    continue;
                }
                $cands[] = ['key' => "pa:{$rel->parent_id}:{$rel->student_id}", 'student_id' => $student, 'name' => (string) $a->full_name, 'phone' => $a->phone, 'whatsapp' => $a->whatsapp,
                    'email' => $a->email, 'relation' => $rel->relation, 'is_primary' => (bool) $rel->is_primary, 'address' => $a->address, 'id' => "student:{$rel->student_id}"];
            }
        }
        if ($c->reader->has('tbl_guardians')) {
            $sis = $c->reader->all('tbl_students', ['id', 'student_id'])->pluck('student_id', 'id');
            foreach ($c->reader->all('tbl_guardians', ['id', 'sis_student_id', 'relation', 'full_name', 'phone', 'whatsapp', 'email', 'is_primary', 'address']) as $g) {
                $legacyStudent = $sis[$g->sis_student_id] ?? null;
                if ($legacyStudent === null || ($student = $sid($legacyStudent)) === null) {
                    continue;
                }
                $cands[] = ['key' => "tg:{$g->id}", 'student_id' => $student, 'name' => (string) $g->full_name, 'phone' => $g->phone, 'whatsapp' => $g->whatsapp,
                    'email' => $g->email, 'relation' => $g->relation, 'is_primary' => (bool) $g->is_primary, 'address' => $g->address, 'id' => "student:{$legacyStudent}"];
            }
        }
        foreach ($c->reader->all('students', ['id', 'parent_1_name', 'parent_1_phone', 'parent_1_whatsapp', 'parent_1_email']) as $s) {
            if (($student = $sid($s->id)) === null) {
                continue;
            }
            $cands[] = ['key' => "s1:{$s->id}", 'student_id' => $student, 'name' => (string) $s->parent_1_name, 'phone' => $s->parent_1_phone, 'whatsapp' => $s->parent_1_whatsapp,
                'email' => $s->parent_1_email, 'relation' => null, 'is_primary' => true, 'address' => null, 'id' => "student:{$s->id}"];
        }
        (new GuardianImporter)->run($c, $map, $cands);
    }
}
