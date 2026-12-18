<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\ClassStaffBook;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ProbeFormat;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * [13b B3, PRIMARY:src/01_Core.js Staff.HomeroomClass / AssistantClass, Classes.HomeroomEmail] The Staff tab wins: a homeroom or assistant row
 * comes from the teacher's own HomeroomClass or AssistantClass cell. The Classes tab is only checked against it. A cell is one class (never split).
 * Assistants exist only here; v1 secondary has none.
 */
class PrimaryHomeroomStep
{
    private const MULTI = '/[,;\/&+]|\band\b/iu';

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $setup = new TeachingSetup;
        $map = new IdMap('primary');
        $classes = new ClassMapper;
        $users = DB::table('users')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [ProbeFormat::key($e) => (int) $id])->all();
        $book = new ClassStaffBook($map);

        /** @var array<int, list<string>> $homerooms class id => staff emails */
        $homerooms = [];
        $offers = [];
        foreach ($sheet->rows('Staff') as $row) {
            $email = ProbeFormat::key($row['SchoolEmail'] ?? '');
            foreach (['HomeroomClass' => 'homeroom', 'AssistantClass' => 'assistant'] as $col => $role) {
                $cell = Text::clean($row[$col] ?? '');
                if ($cell === '' || $email === '') {
                    continue;
                }
                $ref = 'staff-row:'.$row['_row'];
                if (preg_match(self::MULTI, $cell) === 1) {
                    $r->count('class_staff', 'CLASSNAME_MULTI', 1, $ref);

                    continue;
                }
                $class = $classes->resolve($cell);
                if ($class === null) {
                    $r->count('class_staff', 'CLASS_UNMAPPED', 1, $ref);
                    $r->count('class_unmapped_shape', 'shape_'.preg_replace('/[^a-z_-]/', '', Text::shape($cell, 20)));

                    continue;
                }
                if ($role === 'homeroom') {
                    $homerooms[$class->id][] = $email;
                }
                $offers[] = [$role, $email, $class->id, $ref, ClassMapper::key($cell)];
            }
        }

        $conflicted = [];
        foreach ($homerooms as $class => $emails) {
            if (count(array_unique($emails)) > 1) {
                $conflicted[$class] = true;
                $r->count('class_staff', 'HOMEROOM_CONFLICT', 1, "class:{$class}");
            }
        }
        foreach ($offers as [$role, $email, $class, $ref, $key]) {
            if ($role === 'homeroom' && isset($conflicted[$class])) {
                continue;
            }
            $user = $users[$email] ?? null;
            if ($user === null) {
                $r->count('class_staff', 'TEACHER_NOT_IMPORTED', 1, $ref);

                continue;
            }
            if (! $setup->isStaff($user)) {
                $r->count('class_staff', 'TEACHER_NOT_STAFF', 1, $ref);

                continue;
            }
            $book->offer($r, 'pstaff-'.substr(sha1("{$role}|{$email}|{$key}"), 0, 16), $ref, $user, $class, $role);
        }

        $seen = [];
        foreach ($sheet->rows('Classes') as $row) {
            $class = $classes->resolve(Text::clean($row['ClassName'] ?? ''));
            if ($class === null) {
                continue;
            }
            $seen[$class->id] = true;
            $ref = "class:{$class->id}";
            $classesTab = ProbeFormat::key($row['HomeroomEmail'] ?? '');
            $staffTab = array_values(array_unique($homerooms[$class->id] ?? []));
            if ($classesTab === '' && $staffTab !== []) {
                $r->count('class_staff', 'CLASSES_TAB_HOMEROOM_BLANK', 1, $ref);
            } elseif ($classesTab !== '' && $staffTab === []) {
                $r->count('class_staff', 'HOMEROOM_MISMATCH_HELD', 1, $ref);
            } elseif ($classesTab !== '' && ! in_array($classesTab, $staffTab, true)) {
                $r->count('class_staff', 'HOMEROOM_MISMATCH', 1, $ref);
            }
            if ($classesTab === '' && $staffTab === []) {
                $r->count('class_staff', 'CLASS_NO_HOMEROOM', 1, $ref);
            }
        }
        $r->line($book->expected());
        if ($c->apply) {
            $book->write($c);
        }
    }
}
