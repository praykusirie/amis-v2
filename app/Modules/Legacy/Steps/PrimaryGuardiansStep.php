<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\GuardianImporter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;

/** [PRIMARY:01_Core.js COL.STUDENTS, 09_ParentNames.js] Parent 1 (ParentEmail, ParentPhone) and parent 2 (Parent2Email, Parent2Phone). */
class PrimaryGuardiansStep
{
    public function run(ImportContext $c): void
    {
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $map = new IdMap('primary');
        $students = $map->all('student');
        $cands = [];
        foreach ($sheet->rows('Students') as $row) {
            $adm = trim($row['AdmissionNo'] ?? '');
            if ($adm === '' || ! isset($students[$adm])) {
                continue;
            }
            foreach ([1 => ['Parent1FirstName', 'Parent1LastName', 'ParentPhone', 'ParentEmail'], 2 => ['Parent2FirstName', 'Parent2LastName', 'Parent2Phone', 'Parent2Email']] as $slot => [$f, $l, $p, $e]) {
                $cands[] = ['key' => "{$adm}:{$slot}", 'student_id' => $students[$adm]['new_id'], 'name' => trim(($row[$f] ?? '').' '.($row[$l] ?? '')),
                    'phone' => $row[$p] ?? null, 'whatsapp' => null, 'email' => $row[$e] ?? null, 'relation' => null, 'is_primary' => $slot === 1, 'address' => null, 'id' => $adm];
            }
        }
        (new GuardianImporter)->run($c, $map, $cands);
    }
}
