<?php

namespace Tests\Feature\Planning;

use App\Models\User;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Planning\Actions\StageSchemeImportAction;
use App\Modules\Planning\Exceptions\SchemeImportException;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\SchemeColumnMapper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\Support\SchemeFiles;
use Tests\TestCase;
use ZipArchive;

/** 8a-4: upload an existing scheme. Same permission as writing the scheme; drafts only; never overwrites; the same file twice changes nothing. */
class SchemeImportTest extends TestCase
{
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;
    use SchemeFiles;

    private Term $planTerm;

    private SchoolClass $y10;

    private SchoolClass $y3;

    private Subject $physics;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->planTerm = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => 'Term 2', 'sort_order' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-03-26']);
        [$this->y10, $this->y3] = [$this->classOf('Year 10'), $this->classOf('Year 3')];
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
    }

    private function upload(User $user, UploadedFile $file, ?SchoolClass $class = null, ?Subject $subject = null)
    {
        return $this->actingAs($user)->post(route('planning.import.store'), [
            'class_id' => ($class ?? $this->y10)->id, 'subject_id' => ($subject ?? $this->physics)->id, 'term_id' => $this->planTerm->id, 'file' => $file,
        ]);
    }

    private function staged(User $user, UploadedFile $file, ?SchoolClass $class = null, ?Subject $subject = null): Import
    {
        $this->upload($user, $file, $class, $subject)->assertSessionHasNoErrors()->assertRedirect();

        return Import::where('type', 'scheme')->latest('id')->firstOrFail();
    }

    /** @param  array<int|string, string>  $types */
    private function commit(User $user, Import $import, array $types = [])
    {
        return $this->actingAs($user)->post(route('planning.import.commit', $import), ['types' => $types]);
    }

    private function mathsTeacherFile(): UploadedFile
    {
        return $this->xlsx([
            self::SECONDARY,
            ['Week 1 (4-8 Jan)', 'Atoms', "* Know the atom\n* Draw it", 'Lecture', 'Book 1', 'Went well'],
            ['Week 2', 'Forces', 'Newton', 'Experiment', 'Lab', ''],
            ['Week 3', 'Exam week', '', '', '', ''],
            ['Week 4', 'Mid-term break', '', '', '', ''],
        ]);
    }

    private function week(int $week, int $day = 0, ?SchoolClass $c = null, ?Subject $s = null): ?SchemeRow
    {
        return SchemeRow::where(['term_id' => $this->planTerm->id, 'class_id' => ($c ?? $this->y10)->id, 'subject_id' => ($s ?? $this->physics)->id, 'week_no' => $week, 'day_no' => $day])->first();
    }

    // ── the happy path ───────────────────────────────────────────────────────

    public function test_a_teacher_uploads_maps_previews_and_imports_drafts_and_the_file_is_deleted(): void
    {
        $import = $this->staged($this->teacher, $this->mathsTeacherFile());
        $page = $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->assertOk()->viewData('page')['props'];

        $this->assertNull($page['mapping_error']);
        $this->assertSame(['Week/Date', 'Topic/Unit', 'Objective', 'Activities', 'Resources/Reference', 'Remarks/Reflection'], $page['headers']);
        $this->assertSame(['week' => 0, 'day' => null, 'topic' => 1, 'subtopic' => null, 'objective' => 2, 'activities' => 3, 'resources' => 4, 'assessment_notes' => null, 'reflection' => 5, 'type' => null], $page['mapping']);
        $this->assertSame([1, 2, 3, 4], array_column($page['rows'], 'week_no'));
        $this->assertSame(['teaching', 'teaching', 'assessment', 'break'], array_column($page['rows'], 'row_type'));
        $this->assertSame([false, false, true, true], array_column($page['rows'], 'suggested'));
        $this->assertNull($this->week(1), 'previewing writes nothing to the scheme');

        $stored = $import->stored_path;
        $this->commit($this->teacher, $import)->assertRedirect()->assertSessionHas('message');

        $w1 = $this->week(1);
        $this->assertSame(['draft', $this->teacher->id, 'teaching', 'Atoms', "* Know the atom\n* Draw it", 'Went well'], [$w1->status, $w1->owner_id, $w1->row_type, $w1->topic, $w1->objective, $w1->reflection]);
        $this->assertSame('assessment', $this->week(3)->row_type);
        $this->assertSame('break', $this->week(4)->row_type);
        $this->assertSame(12, SchemeRow::where(['class_id' => $this->y10->id, 'subject_id' => $this->physics->id])->count(), 'Set up this term ran first: one row per real week');
        $this->assertSame(['2027-01-04', '2027-01-08'], [$w1->week_start->toDateString(), $w1->week_end->toDateString()], 'dates come from the term, never from the file');
        Storage::disk('private')->assertMissing($stored);
        $import->refresh();
        $this->assertSame(['completed', ''], [$import->status, $import->stored_path]);
        $this->assertSame(0, ImportRow::where('import_id', $import->id)->whereNotNull('payload')->count());
    }

    public function test_the_same_file_twice_creates_and_fills_nothing_the_second_time(): void
    {
        $this->commit($this->teacher, $this->staged($this->teacher, $this->mathsTeacherFile()))->assertRedirect();
        $before = SchemeRow::orderBy('id')->get(['id', 'topic', 'version', 'status'])->toArray();

        $second = $this->staged($this->teacher, $this->mathsTeacherFile());
        $preview = $this->actingAs($this->teacher)->get(route('planning.import.show', $second))->viewData('page')['props']['rows'];
        $this->assertSame(['skipped', 'skipped', 'skipped', 'skipped'], array_column($preview, 'status'));
        $this->commit($this->teacher, $second)->assertSessionHas('message', 'Imported as drafts: 0 filled, 0 added, 0 left as they were.');

        $this->assertSame($before, SchemeRow::orderBy('id')->get(['id', 'topic', 'version', 'status'])->toArray());
        $this->assertSame(1, SchemeRow::where(['term_id' => $this->planTerm->id, 'class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'week_no' => 1])->count());
    }

    public function test_a_row_with_text_a_submitted_approved_or_rejected_row_and_a_holiday_row_are_never_touched(): void
    {
        SchoolClosure::create(['start_date' => '2027-01-25', 'end_date' => '2027-01-29', 'reason' => 'Mid-term closure', 'created_by' => $this->teacher->id]);
        $this->actingAs($this->teacher)->post(route('planning.schemes.setup', [$this->y10, $this->physics]), ['term_id' => $this->planTerm->id]);
        $this->week(2)->update(['topic' => 'My own text']);
        $this->week(3)->update(['status' => 'approved']);
        $this->week(5)->update(['status' => 'rejected']);
        $this->week(6)->update(['status' => 'submitted']);
        $file = $this->xlsx([self::SECONDARY, ['Week 1', 'New topic', '', '', '', ''], ['Week 2', 'Overwrite me', '', '', '', ''], ['Week 3', 'x', '', '', '', ''], ['Week 4', 'x', '', '', '', ''],
            ['Week 5', 'x', '', '', '', ''], ['Week 6', 'x', '', '', '', '']]);
        $this->assertSame('holiday', $this->week(4)->row_type, 'the closure of 25 to 29 January made week 4 a holiday row');

        $import = $this->staged($this->teacher, $file);
        $this->commit($this->teacher, $import)->assertRedirect();

        $this->assertSame('New topic', $this->week(1)->topic);
        $this->assertSame(['My own text', 1], [$this->week(2)->topic, $this->week(2)->version]);
        foreach ([3 => 'approved', 5 => 'rejected', 6 => 'submitted'] as $w => $status) {
            $this->assertSame([$status, null], [$this->week($w)->status, $this->week($w)->topic], "week {$w}");
        }
        $this->assertSame(['holiday', 'Mid-term closure'], [$this->week(4)->row_type, $this->week(4)->topic]);
    }

    public function test_a_week_the_term_does_not_have_is_created_as_a_draft_with_free_dates(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([self::SECONDARY, ['Week 14', 'Revision', '', '', '', '']]));
        $this->commit($this->teacher, $import)->assertRedirect();

        $row = $this->week(14);
        $this->assertSame(['draft', $this->teacher->id, null], [$row->status, $row->owner_id, $row->week_start]);
    }

    public function test_a_primary_scheme_is_read_one_row_per_day(): void
    {
        $eng = $this->makeSubject('English', 'primary');
        $hp = $this->makeUser('head_of_primary', 'primary');
        $file = $this->xlsx([self::PRIMARY,
            ['Week 1 (4-8 Jan)', 'Monday', 'Letters', 'A to E', 'Say them', 'Cards', 'CW', 'Oral', ''],
            ['', 'Tue', 'Letters', 'F to J', 'Say them', 'Cards', 'HW', '', ''],
            ['', 'Wednesday', 'Public holiday', '', '', '', '', '', 'Closed'],
        ]);

        $import = $this->staged($hp, $file, $this->y3, $eng);
        $rows = $this->actingAs($hp)->get(route('planning.import.show', $import))->viewData('page')['props']['rows'];
        $this->assertSame([[1, 1], [1, 2], [1, 3]], array_map(fn ($r) => [$r['week_no'], $r['day_no']], $rows), 'the empty Week cells are filled from the row above (on by default)');
        $this->assertSame('holiday', $rows[2]['row_type']);

        $this->commit($hp, $import, [$rows[2]['id'] => 'holiday'])->assertRedirect();
        $this->assertSame(60, SchemeRow::where('class_id', $this->y3->id)->count());
        $mon = $this->week(1, 1, $this->y3, $eng);
        $this->assertSame(['Letters', 'A to E', 'Oral', 'Cards'], [$mon->topic, $mon->subtopic, $mon->assessment_notes, $mon->resources]);
        $this->assertSame('Closed', $this->week(1, 3, $this->y3, $eng)->reflection);
    }

    // ── fill down, mapping, row checks ───────────────────────────────────────

    public function test_fill_down_for_week_day_and_text_can_be_switched_and_text_is_off_by_default(): void
    {
        $eng = $this->makeSubject('English', 'primary');
        $hp = $this->makeUser('head_of_primary', 'primary');
        $file = fn () => $this->xlsx([self::PRIMARY, ['Week 1', 'Mon', 'Letters', '', '', '', '', '', ''], ['', '', '', '', '', '', '', '', '']  /* blank row: ignored */, ['', 'Tue', '', '', '', '', '', '', '']]);
        $map = fn (Import $i, array $over) => $this->actingAs($hp)->post(route('planning.import.map', $i), $over + ['mapping' => $i->fresh()->options['mapping'], 'fill_week' => true, 'fill_day' => false, 'fill_text' => false])->assertRedirect();
        $rows = fn (Import $i) => $this->actingAs($hp)->get(route('planning.import.show', $i))->viewData('page')['props']['rows'];

        $import = $this->staged($hp, $file(), $this->y3, $eng);
        $this->assertSame([[1, 1, 'new'], [1, 2, 'error']], array_map(fn ($r) => [$r['week_no'], $r['day_no'], $r['status']], $rows($import)), 'week filled, text not: the Tuesday topic is empty');

        $map($import, ['fill_text' => true]);
        $this->assertSame(['new', 'new'], array_column($rows($import), 'status'));
        $this->assertSame('Letters', $rows($import)[1]['topic']);

        $map($import, ['fill_week' => false]);
        $this->assertSame(['new', 'error'], array_column($rows($import), 'status'));
        $this->assertStringContainsString('No week number', $rows($import)[1]['messages'][0]['text']);
    }

    public function test_the_teacher_can_change_the_column_choices_and_the_preview_follows(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([['Week', 'Topic', 'Notes'], ['Week 1', 'First', 'Second']]));
        $this->assertSame('First', $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props']['rows'][0]['topic'] ?? null);

        $this->actingAs($this->teacher)->post(route('planning.import.map', $import), ['mapping' => ['week' => 0, 'topic' => 2], 'fill_week' => true])->assertRedirect();

        $this->assertSame('Second', $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props']['rows'][0]['topic']);
    }

    public function test_a_missing_week_column_is_said_plainly_and_nothing_can_be_imported(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([['Topic', 'Objective'], ['Atoms', 'x']]));

        $props = $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props'];
        $this->assertSame('Choose the Week column.', $props['mapping_error']);
        $this->commit($this->teacher, $import)->assertSessionHasErrors('import');
        $this->assertSame(0, SchemeRow::count());
    }

    public function test_every_problem_row_is_listed_and_only_good_rows_are_imported(): void
    {
        $long = str_repeat('x', 4001);
        $file = $this->csv([
            ['Week', 'Topic', 'Objective', 'Type'],
            ['Week 1', 'Good', 'ok', ''],
            ['Intro', 'No number', '', ''],
            ['Week 2', '', 'empty topic', ''],
            ['Week 3', 'Long', $long, ''],
            ['Week 4', 'Odd type', '', 'surprise'],
            ['Week 1', 'Same week again', '', ''],
            ['Week 40', 'Too far', '', ''],
            ['Week 5', 'Free week', '', 'break'],
            ['Week 6', '', '', 'holiday'],
        ]);
        $import = $this->staged($this->teacher, $file);

        $rows = $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props']['rows'];
        $this->assertSame(['new', 'error', 'error', 'error', 'error', 'duplicate', 'error', 'new', 'new'], array_column($rows, 'status'));
        $text = fn (int $i) => $rows[$i]['messages'][0]['text'];
        $this->assertStringContainsString('No week number', $text(1));
        $this->assertStringContainsString('topic is empty', $text(2));
        $this->assertStringContainsString('too long', $text(3));
        $this->assertStringContainsString('Unknown row type', $text(4));
        $this->assertStringContainsString('Same week and day as file row 2', $text(5));
        $this->assertStringContainsString('between 1 and 30', $text(6));

        $this->commit($this->teacher, $import)->assertRedirect();
        $this->assertSame(['Good', null, null], [$this->week(1)->topic, $this->week(2)->topic, $this->week(3)->topic]);
        $this->assertSame(['break', 'holiday'], [$this->week(5)->row_type, $this->week(6)->row_type]);
    }

    public function test_a_date_in_the_week_cell_outside_the_term_is_a_warning_only(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([self::SECONDARY, ['Week 1 (5-9 Jan 2026)', 'Atoms', '', '', '', ''], ['Week 2 (11-15 Jan)', 'Forces', '', '', '', '']]));

        $rows = $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props']['rows'];

        $this->assertSame(['new', 'new'], array_column($rows, 'status'));
        $this->assertSame('warning', $rows[0]['messages'][0]['level']);
        $this->assertSame([], $rows[1]['messages']);
    }

    public function test_a_csv_with_a_bom_and_semicolons_is_read(): void
    {
        $import = $this->staged($this->teacher, $this->csv([self::SECONDARY, ['Week 1', 'Atoms; molecules', 'Know', 'Do', 'Book', 'Fine']], delimiter: ';', bom: true));

        $page = $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props'];

        $this->assertSame('Week/Date', $page['headers'][0], 'the BOM is stripped');
        $this->assertSame('Atoms; molecules', $page['rows'][0]['topic']);
    }

    public function test_cells_are_text_a_formula_looking_value_is_stored_as_typed_and_html_stays_plain_text(): void
    {
        $values = ['=HYPERLINK("http://example.test","click")', '+SUM(A1:A9)', '-2+3', '@cmd', '<script>alert(1)</script>'];
        $rows = [self::SECONDARY];
        foreach ($values as $i => $v) {
            $rows[] = ['Week '.($i + 1), $v, $v, '', '', ''];
        }
        $this->commit($this->teacher, $import = $this->staged($this->teacher, $this->xlsx($rows)))->assertRedirect();

        foreach ($values as $i => $v) {
            $row = $this->week($i + 1);
            $this->assertSame([$v, $v], [$row->topic, $row->objective], 'week '.($i + 1));
        }
        $page = $this->actingAs($this->teacher)->get(route('planning.schemes.show', [$this->y10, $this->physics, 'term' => $this->planTerm->id]))->viewData('page')['props']['rows'];
        $this->assertSame($values[4], $page[4]['topic'], 'sent to the page as a string; React renders it escaped');
    }

    public function test_the_type_a_teacher_picks_in_the_preview_wins_and_an_empty_topic_cannot_be_imported_as_teaching(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([self::SECONDARY, ['Week 1', 'Exam week', '', '', '', ''], ['Week 2', 'Atoms', '', '', '', '']]));
        $rows = $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->viewData('page')['props']['rows'];

        $this->commit($this->teacher, $import, [$rows[0]['id'] => 'teaching', $rows[1]['id'] => 'break'])->assertRedirect();

        $this->assertSame(['teaching', 'break'], [$this->week(1)->row_type, $this->week(2)->row_type]);
        $this->commit($this->teacher, $this->staged($this->teacher, $this->xlsx([self::SECONDARY, ['Week 9', 'x', '', '', '', '']])), ['1' => 'nonsense'])->assertSessionHasErrors('types.1');
    }

    // ── who may do it ────────────────────────────────────────────────────────

    public function test_only_the_pair_a_user_may_write_can_be_uploaded_to(): void
    {
        $other = $this->makeUser('subject_teacher');
        $this->assignTeacher($other, $this->classOf('Year 11'), $this->physics);
        $maths = $this->makeSubject('Mathematics', 'igcse');
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $file = fn () => $this->xlsx([self::SECONDARY, ['Week 1', 'Atoms', '', '', '', '']]);

        $this->upload($other, $file())->assertForbidden();
        $this->upload($this->teacher, $file(), null, $maths)->assertForbidden();
        $this->upload($this->teacher, $file(), $this->classOf('Year 11'))->assertForbidden();
        $this->upload($deputy, $file())->assertForbidden();
        $this->upload($this->makeUser('assistant_teacher'), $file())->assertForbidden();
        $this->upload($this->makeUser('parent'), $file())->assertForbidden();
        $this->assertSame([0, 0], [Import::count(), count(Storage::disk('private')->allFiles())]);

        $this->actingAs($other)->get(route('planning.import.create', ['class' => $this->y10->id, 'subject' => $this->physics->id, 'term' => $this->planTerm->id]))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('planning.import.create', ['class' => $this->y10->id, 'subject' => $this->physics->id, 'term' => $this->planTerm->id]))->assertOk();
        $this->actingAs($this->teacher)->get(route('planning.import.create', ['class' => 'x', 'subject' => $this->physics->id, 'term' => $this->planTerm->id]))->assertNotFound();
    }

    public function test_the_class_subject_and_term_come_from_the_screen_not_the_file(): void
    {
        $file = $this->xlsx([['Class', 'Subject', ...self::SECONDARY], ['Year 11', 'Chemistry', 'Week 1', 'Atoms', '', '', '', '']]);
        $import = $this->staged($this->teacher, $file);
        $this->commit($this->teacher, $import)->assertRedirect();

        $this->assertSame([$this->y10->id], SchemeRow::distinct()->pluck('class_id')->all());
        $this->assertSame([$this->physics->id], SchemeRow::distinct()->pluck('subject_id')->all());
    }

    public function test_another_users_import_is_a_404_for_every_step_even_for_an_admin(): void
    {
        $import = $this->staged($this->teacher, $this->mathsTeacherFile());
        $admin = $this->makeUser('admin');
        $other = $this->makeUser('subject_teacher');
        $this->assignTeacher($other, $this->y10, $this->physics);

        foreach ([$admin, $other] as $user) {
            $this->actingAs($user)->get(route('planning.import.show', $import))->assertNotFound();
            $this->actingAs($user)->post(route('planning.import.map', $import), ['mapping' => []])->assertNotFound();
            $this->commit($user, $import)->assertNotFound();
            $this->actingAs($user)->delete(route('planning.import.cancel', $import))->assertNotFound();
        }
        $this->assertSame('ready', $import->fresh()->status);
    }

    public function test_a_user_who_lost_the_right_to_write_is_refused_at_every_step(): void
    {
        $import = $this->staged($this->teacher, $this->mathsTeacherFile());
        DB::table('teacher_assignments')->where('user_id', $this->teacher->id)->delete();

        $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('planning.import.map', $import), ['mapping' => []])->assertForbidden();
        $this->commit($this->teacher, $import)->assertForbidden();
        $this->actingAs($this->teacher)->delete(route('planning.import.cancel', $import))->assertForbidden();
        $this->assertSame(0, SchemeRow::count());
    }

    public function test_a_scheme_import_is_invisible_to_the_shared_imports_routes_and_policy(): void
    {
        $import = $this->staged($this->teacher, $this->mathsTeacherFile());
        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');

        foreach ([$this->teacher, $admin, $super] as $user) {
            foreach (['imports.show', 'imports.status', 'imports.result', 'imports.export-errors'] as $name) {
                $this->actingAs($user)->get(route($name, $import->id))->assertNotFound();
            }
            $this->actingAs($user)->post(route('imports.commit', $import->id))->assertNotFound();
            $this->actingAs($user)->post(route('imports.cancel', $import->id))->assertNotFound();
        }
        $this->assertFalse($admin->can('create', [Import::class, 'scheme']));
        $this->assertFalse($admin->can('view', $import));
        $this->assertSame('ready', $import->fresh()->status);
    }

    // ── the file ─────────────────────────────────────────────────────────────

    /** @return array<string, array{UploadedFile, string}> */
    private function badFiles(): array
    {
        $bomb = (string) tempnam(sys_get_temp_dir(), 'zb');
        $zip = new ZipArchive;
        $zip->open($bomb, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('xl/sheet.xml', str_repeat('0', 21 * 1024 * 1024));
        $zip->close();
        $bombFile = UploadedFile::fake()->createWithContent('bomb.xlsx', (string) file_get_contents($bomb));
        unlink($bomb);

        return [
            'macro xlsx renamed' => [$this->office('scheme.xlsx', 'xl/', ['xl/vbaProject.bin']), 'macros'],
            'oversize csv' => [UploadedFile::fake()->createWithContent('big.csv', "Week,Topic\n".str_repeat("1,aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa\n", 150000)), 'larger than 5 MB'],
            'word' => [$this->office('scheme.docx', 'word/'), 'Copy the table into Excel or save it as CSV'],
            'pdf' => [$this->pdf('scheme.pdf'), 'Copy the table into Excel or save it as CSV'],
            'pdf renamed csv' => [$this->pdf('scheme.csv'), 'does not match a CSV'],
            'text renamed xlsx' => [UploadedFile::fake()->createWithContent('scheme.xlsx', "Week,Topic\n1,Atoms\n"), 'does not match an Excel'],
            'zip bomb' => [$bombFile, 'too large once opened'],
            'other type' => [UploadedFile::fake()->createWithContent('scheme.exe', 'MZ'), 'Use an Excel'],
        ];
    }

    public function test_a_bad_file_is_refused_with_a_plain_message_and_nothing_is_stored(): void
    {
        foreach ($this->badFiles() as $label => [$file, $message]) {
            $this->upload($this->teacher, $file)->assertSessionHasErrors('file');
            $this->assertStringContainsString($message, session('errors')->first('file'), $label);
        }
        $this->assertSame([0, []], [Import::count(), Storage::disk('private')->allFiles()]);
    }

    public function test_the_action_checks_the_file_again_when_called_directly(): void
    {
        foreach ($this->badFiles() as $label => [$file, $message]) {
            try {
                app(StageSchemeImportAction::class)->upload($file, $this->y10, $this->physics, $this->planTerm, $this->teacher);
                $this->fail("{$label} was accepted");
            } catch (SchemeImportException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $label);
            }
        }
        $this->assertSame([0, []], [Import::count(), Storage::disk('private')->allFiles()]);
    }

    public function test_the_action_refuses_a_pair_the_user_may_not_write_before_it_touches_the_file(): void
    {
        $this->expectException(AuthorizationException::class);

        app(StageSchemeImportAction::class)->upload($this->xlsx([self::SECONDARY, ['Week 1', 'x', '', '', '', '']]), $this->y10, $this->physics, $this->planTerm, $this->makeUser('assistant_teacher'));
    }

    public function test_four_hundred_rows_are_fine_and_four_hundred_and_one_are_refused(): void
    {
        $rows = fn (int $n) => [self::SECONDARY, ...array_map(fn ($i) => ['Week '.(($i % 30) + 1), "Topic {$i}", '', '', '', ''], range(1, $n))];

        $this->upload($this->teacher, $this->csv($rows(400)))->assertSessionHasNoErrors();
        $this->upload($this->teacher, $this->csv($rows(401)))->assertSessionHasErrors('file');
        $this->assertStringContainsString('more than 400 rows', session('errors')->first('file'));
        $this->upload($this->teacher, $this->xlsx($rows(401)))->assertSessionHasErrors('file');
        $this->assertSame(1, Import::count());
    }

    public function test_the_stored_file_has_a_random_name_in_private_storage_and_the_name_is_never_kept(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([self::SECONDARY, ['Week 1', 'Atoms', '', '', '', '']], 'My Secret Scheme.xlsx'));

        $this->assertMatchesRegularExpression('#^imports/[0-9a-f-]{36}\.xlsx$#', $import->stored_path);
        $this->assertStringNotContainsString('Secret', (string) $import->original_filename);
        Storage::disk('private')->assertExists($import->stored_path);
    }

    public function test_cancel_deletes_the_file_and_the_text_and_the_import_is_gone_for_good(): void
    {
        $import = $this->staged($this->teacher, $this->mathsTeacherFile());
        $stored = $import->stored_path;

        $this->actingAs($this->teacher)->delete(route('planning.import.cancel', $import))->assertRedirect();

        Storage::disk('private')->assertMissing($stored);
        $this->assertSame(['cancelled', 0], [$import->fresh()->status, ImportRow::where('import_id', $import->id)->whereNotNull('payload')->count()]);
        $this->actingAs($this->teacher)->get(route('planning.import.show', $import))->assertNotFound();
        $this->commit($this->teacher, $import)->assertNotFound();
        $this->assertSame(0, SchemeRow::count());
    }

    public function test_a_second_commit_of_the_same_import_is_refused_and_changes_nothing(): void
    {
        $import = $this->staged($this->teacher, $this->mathsTeacherFile());
        $this->commit($this->teacher, $import)->assertRedirect();
        $count = SchemeRow::count();

        $this->commit($this->teacher, $import)->assertNotFound();
        $this->assertSame($count, SchemeRow::count());
    }

    public function test_the_audit_holds_ids_and_counts_only(): void
    {
        $import = $this->staged($this->teacher, $this->xlsx([self::SECONDARY, ['Week 1', 'Canary topic text', 'Canary objective', '', '', '']], 'Canary file name.xlsx'));
        $this->commit($this->teacher, $import);

        $rows = DB::table('audit_events')->whereIn('action', ['scheme.import_staged', 'scheme.import_committed'])->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString('Canary', (string) $row->after_json);
            $this->assertSame($this->teacher->id, (int) $row->actor_id);
        }
        $committed = json_decode((string) $rows->firstWhere('action', 'scheme.import_committed')->after_json, true);
        $this->assertSame(['filled' => 1, 'created' => 0, 'skipped' => 0], array_intersect_key($committed, array_flip(['filled', 'created', 'skipped'])));
    }

    public function test_the_templates_hold_the_teachers_own_column_labels_and_no_data(): void
    {
        $secondary = $this->actingAs($this->teacher)->get(route('planning.import.template', ['level' => 'secondary']))->assertOk();
        $primary = $this->actingAs($this->teacher)->get(route('planning.import.template', ['level' => 'primary']))->assertOk();

        $this->assertSame("\xEF\xBB\xBFWeek/Date,Topic/Unit,Objective,Activities,Resources/Reference,Remarks/Reflection\n", $secondary->streamedContent());
        $this->assertStringContainsString('Week,Day,Topic,Subtopic,"Lesson Objectives",Resources/Materials,"Activities (CW / HW / Project)","Assessment Notes",Remarks', $primary->streamedContent());
        $this->actingAs($this->teacher)->get(route('planning.import.template', ['level' => 'x']))->assertNotFound();
        $this->actingAs($this->makeUser('parent'))->get(route('planning.import.template', ['level' => 'primary']))->assertForbidden();
    }

    public function test_the_header_labels_of_both_levels_are_matched_without_help(): void
    {
        $secondary = SchemeColumnMapper::auto(self::SECONDARY);
        $primary = SchemeColumnMapper::auto(self::PRIMARY);

        $this->assertSame(['week' => 0, 'topic' => 1, 'objective' => 2, 'activities' => 3, 'resources' => 4, 'reflection' => 5], array_filter($secondary, fn ($v) => $v !== null));
        $this->assertSame(['week' => 0, 'day' => 1, 'topic' => 2, 'subtopic' => 3, 'objective' => 4, 'activities' => 6, 'resources' => 5, 'assessment_notes' => 7, 'reflection' => 8], array_filter($primary, fn ($v) => $v !== null));
    }
}
