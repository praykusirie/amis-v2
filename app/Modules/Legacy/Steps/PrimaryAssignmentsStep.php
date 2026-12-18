<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Models\SchoolClass;
use App\Modules\Legacy\Services\AssignmentBook;
use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\TeachingSetup;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ProbeFormat;
use App\Modules\Legacy\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * [13b B2, PRIMARY:src/01_Core.js COL.STAFF_SUBJECTS, staffCanAccessSubjectClass_] Staff_Subjects (TeacherEmail, SubjectName, ClassName) for the current year.
 * One row is one class: a cell with several classes is held, never split. The teacher is matched by email (trimmed, case-folded),
 * the subject by name in the primary section ("ICT" is Computing), the class by the resolver the primary students step uses.
 */
class PrimaryAssignmentsStep
{
    private const ALIAS = ['ict' => 'computing'];

    /** Characters or the word that separate several classes in one cell. */
    private const MULTI = '/[,;\/&+]|\band\b/iu';

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $setup = new TeachingSetup;
        $map = new IdMap('primary');
        $classes = new ClassMapper;
        $inStaff = [];
        foreach ($sheet->rows('Staff') as $row) {
            $inStaff[ProbeFormat::key($row['SchoolEmail'] ?? '')] = true;
        }
        $users = DB::table('users')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [ProbeFormat::key($e) => (int) $id])->all();
        // [3.5b] where a CPA subject is offered; a subject with no rows there is offered in every year of its section.
        $offered = [];
        foreach (DB::table('scheme_subject_year_groups')->get(['subject_id', 'year_group_id']) as $o) {
            $offered[(int) $o->subject_id][(int) $o->year_group_id] = true;
        }
        $book = new AssignmentBook($map, $setup->year->id);
        $perClass = [];
        foreach ($sheet->rows('Staff_Subjects') as $row) {
            $ref = 'ssub-row:'.$row['_row'];
            $email = ProbeFormat::key($row['TeacherEmail'] ?? '');
            if ($email === '') {
                $r->count('assignments', 'STAFF_SUBJECT_NO_EMAIL', 1, $ref);

                continue;
            }
            if (! isset($inStaff[$email])) {
                $r->count('assignments', 'TEACHER_NOT_IN_STAFF', 1, $ref);

                continue;
            }
            $user = $users[$email] ?? null;
            if ($user === null) {
                $r->count('assignments', 'TEACHER_NOT_IMPORTED', 1, $ref);

                continue;
            }
            $cell = Text::clean($row['ClassName'] ?? '');
            if ($cell === '') {
                $r->count('assignments', 'CLASSNAME_EMPTY', 1, $ref);

                continue;
            }
            if (preg_match(self::MULTI, $cell) === 1) {
                $r->count('assignments', 'CLASSNAME_MULTI', 1, $ref); // never guessed: the cell is held as it is

                continue;
            }
            $class = $classes->resolve($cell);
            if ($class === null) {
                $r->count('assignments', 'CLASS_UNMAPPED', 1, $ref);
                $r->count('class_unmapped_shape', 'shape_'.preg_replace('/[^a-z_-]/', '', Text::shape($cell, 20)));

                continue;
            }
            $info = $setup->classes[$class->id] ?? null;
            $name = TeachingSetup::key($row['SubjectName'] ?? '');
            $name = self::ALIAS[$name] ?? $name;
            $subject = $name === '' || $info === null ? null : $setup->subject($info['section_id'], $name);
            if ($subject === null) {
                $elsewhere = $name !== '' && $setup->subject($setup->sectionIds['primary'] ?? 0, $name) !== null;
                $r->count('assignments', $elsewhere ? 'SECTION_MISMATCH' : 'SUBJECT_NOT_SEEDED', 1, $ref);

                continue;
            }
            if (isset($offered[$subject['id']]) && ! isset($offered[$subject['id']][$info['year_group_id']])) {
                $r->count('assignments', 'SUBJECT_NOT_OFFERED', 1, $ref);

                continue;
            }
            if (! $setup->isStaff($user)) {
                $r->count('assignments', 'TEACHER_NOT_STAFF', 1, $ref);

                continue;
            }
            $perClass[$class->display_name] = ($perClass[$class->display_name] ?? 0) + 1;
            $book->offer($r, 'ssub-'.substr(sha1("{$email}|{$name}|".ClassMapper::key($cell)), 0, 16), $ref, $user, $class->id, $subject['id']);
        }
        foreach (SchoolClass::with('yearGroup.section')->get() as $class) {
            if ($class->yearGroup->section->code === 'early_years') {
                $r->line("early years class {$class->display_name} assignment rows ".($perClass[$class->display_name] ?? 0));
            }
        }
        $r->line($book->expected($setup->year->year_label));
        if ($c->apply) {
            $book->write($c);
        }
    }
}
