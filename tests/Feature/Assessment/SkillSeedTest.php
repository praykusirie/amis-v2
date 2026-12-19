<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeSkillCategory;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\AuditEvent;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class SkillSeedTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const REAL = 'database/seeders/data/skill_competencies.csv';

    private const FAKE = 'tests/Fixtures/skill_competencies_fake.csv';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    /** @return list<array<string, string>> */
    private function rows(string $path): array
    {
        $lines = array_map(fn ($l) => str_getcsv($l, escape: ''), file(base_path($path), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $head = array_shift($lines);

        return array_map(fn ($l) => array_combine($head, $l), $lines);
    }

    private function version(string $track): SchemeVersion
    {
        return AssessmentScheme::where('name', $track)->firstOrFail()->versions()->orderByDesc('version')->firstOrFail();
    }

    /** Empties a version's content the way it was before this task, so a file can be loaded into it. */
    private function empty(string $track): SchemeVersion
    {
        $version = $this->version($track);
        DB::table('scheme_skill_competencies')->where('scheme_version_id', $version->id)->delete();
        DB::table('scheme_skill_categories')->where('scheme_version_id', $version->id)->delete();

        return $version;
    }

    private function load(string $path): void
    {
        app(AssessmentSchemeSeeder::class)->skillContent(base_path($path));
    }

    /** Tables the seeder reads or writes, compared in full. */
    private const TOUCHED = [
        'assessment_schemes', 'scheme_versions', 'scheme_components', 'scheme_report_subjects', 'scheme_cpa_criteria', 'scheme_subject_year_groups',
        'scheme_skill_categories', 'scheme_skill_competencies', 'rating_scales', 'rating_scale_options', 'grade_scales', 'grade_scale_bands',
        'level_term_schemes', 'year_group_scheme_defaults', 'skill_ratings', 'cpa_ratings', 'numeric_scores', 'subjects', 'audit_events', 'legacy_id_maps',
    ];

    /** @return array<string, string> the touched tables in full, and a row count for every other table, so a rerun that writes anywhere shows */
    private function snapshot(): array
    {
        $out = [];
        foreach (Schema::getTableListing(DB::connection()->getDatabaseName(), false) as $name) {
            $out[$name] = in_array($name, self::TOUCHED, true) ? DB::table($name)->get()->toJson() : (string) DB::table($name)->count();
        }

        return $out;
    }

    /** @param  list<string>  $lines */
    private function fileOf(array $lines, string $header = 'track,category,legacy_name,report_label,sort'): string
    {
        $path = sys_get_temp_dir().'/skill_'.bin2hex(random_bytes(4)).'.csv';
        file_put_contents($path, implode("\n", [$header, ...$lines])."\n");

        return $path;
    }

    public function test_the_real_file_has_20_skill_3_and_23_skill_4_rows_five_categories_and_no_formula_cells(): void
    {
        $rows = $this->rows(self::REAL);

        $this->assertSame(43, count($rows));
        foreach (['Skill-3' => 20, 'Skill-4' => 23] as $track => $expected) {
            $of = array_values(array_filter($rows, fn ($r) => $r['track'] === $track));
            $this->assertCount($expected, $of, $track);
            $this->assertCount($expected, array_unique(array_column($of, 'legacy_name')), "{$track} names are unique");
            $this->assertSame(range(1, $expected), array_map('intval', array_column($of, 'sort')), "{$track} sort runs 1..n");
            $this->assertCount(5, array_unique(array_column($of, 'category')), "{$track} categories");
        }
        $this->assertCount(5, array_unique(array_column($rows, 'category')));
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $this->assertNotSame('', $cell);
                $this->assertFalse(str_contains('=+-@', $cell[0]), 'a cell starts like a formula');
            }
        }
    }

    public function test_the_seeded_database_matches_the_real_file_in_names_labels_categories_and_order(): void
    {
        foreach (['Skill-3', 'Skill-4'] as $track) {
            $expected = array_values(array_filter($this->rows(self::REAL), fn ($r) => $r['track'] === $track));
            $stored = SchemeSkillCompetency::with('category')->where('scheme_version_id', $this->version($track)->id)->orderBy('sort')->get();

            $this->assertSame(
                array_map(fn ($r) => [$r['category'], $r['legacy_name'], $r['report_label'], (int) $r['sort']], $expected),
                $stored->map(fn ($k) => [$k->category->name, $k->legacy_name, $k->report_label, $k->sort])->all(),
                $track,
            );
            $this->assertSame(5, SchemeSkillCategory::where('scheme_version_id', $this->version($track)->id)->count());
        }
    }

    public function test_the_same_name_in_both_tracks_is_two_competencies_and_a_name_repeats_in_no_version(): void
    {
        $name = 'Recognises and reads simple words';
        $rows = SchemeSkillCompetency::where('legacy_name', $name)->get();

        $this->assertCount(2, $rows);
        $this->assertCount(2, $rows->pluck('scheme_version_id')->unique());

        $this->expectException(QueryException::class);
        DB::table('scheme_skill_competencies')->insert([
            'scheme_version_id' => $rows[0]->scheme_version_id, 'category_id' => $rows[0]->category_id,
            'legacy_name' => $name, 'report_label' => 'x', 'sort' => 99, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_fake_fixture_loads_names_labels_categories_and_the_sheets_order(): void
    {
        $this->empty('Skill-3');
        $this->empty('Skill-4');

        $this->load(self::FAKE);

        $three = SchemeSkillCompetency::with('category')->where('scheme_version_id', $this->version('Skill-3')->id)->orderBy('sort')->get();
        $this->assertSame([['Fake Group One', 'Test competency alpha', 'Test label alpha', 1], ['Fake Group One', 'Test competency beta', 'Test label beta', 2], ['Fake Group Two', 'Test competency gamma', 'Test label gamma', 3]],
            $three->map(fn ($k) => [$k->category->name, $k->legacy_name, $k->report_label, $k->sort])->all());
        $four = SchemeSkillCompetency::where('scheme_version_id', $this->version('Skill-4')->id)->orderBy('sort')->pluck('report_label')->all();
        $this->assertSame(['Test label alpha four', 'Test label delta'], $four);
    }

    public function test_running_the_seeder_again_changes_no_table(): void
    {
        // The first run after the terms exist makes their links (as before this task); the next must write nothing anywhere.
        $this->seed(AssessmentSchemeSeeder::class);
        $before = $this->snapshot();

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_version_with_a_term_link_is_left_alone_and_a_new_version_carries_the_file(): void
    {
        $old = $this->empty('Skill-3');
        $link = LevelTermScheme::create([
            'level_term_id' => $this->primaryTerm()->id, 'year_group_id' => $this->classOf('Nursery', null)->year_group_id,
            'entry_kind' => 'skill', 'scheme_version_id' => $old->id, 'source' => 'default',
        ]);

        $this->load(self::FAKE);

        $new = $this->version('Skill-3');
        $this->assertSame($old->version + 1, $new->version);
        $this->assertSame(0, SchemeSkillCompetency::where('scheme_version_id', $old->id)->count());
        $this->assertSame(3, SchemeSkillCompetency::where('scheme_version_id', $new->id)->count());
        $this->assertSame($new->id, $link->fresh()->scheme_version_id);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_links_moved')->count());

        $again = $this->snapshot();
        $this->load(self::FAKE);
        $this->assertSame($again, $this->snapshot());
    }

    public function test_a_version_an_administrator_made_is_never_touched(): void
    {
        $version = $this->empty('Skill-3');
        DB::table('scheme_versions')->where('id', $version->id)->update(['created_by' => User::factory()->create()->id]);
        $before = $this->snapshot();

        $this->load(self::FAKE);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_missing_file_is_skipped_without_writing(): void
    {
        $before = $this->snapshot();

        $this->load('tests/Fixtures/there_is_no_such_file.csv');

        $this->assertSame($before, $this->snapshot());
    }

    /** @return array<string, array{list<string>, string}> */
    public static function badFiles(): array
    {
        $ok = 'Skill-3,Group,Test one,Test one,1';

        return [
            'formula cell' => [[$ok, 'Skill-3,Group,=Test two,Test two,2'], 'row 3'],
            'plus cell' => [[$ok, 'Skill-3,Group,Test two,+Test two,2'], 'row 3'],
            'minus cell' => [[$ok, 'Skill-3,-Group,Test two,Test two,2'], 'row 3'],
            'at cell' => [[$ok, 'Skill-3,Group,@Test two,Test two,2'], 'row 3'],
            'repeated name' => [[$ok, 'Skill-3,Group,Test one,Other label,2'], 'row 3'],
            'repeated sort' => [[$ok, 'Skill-3,Group,Test two,Test two,1'], 'row 3'],
            'unknown track' => [[$ok, 'Skill-5,Group,Test two,Test two,2'], 'row 3'],
            'blank category' => [[$ok, 'Skill-3,,Test two,Test two,2'], 'row 3'],
            'bad sort' => [[$ok, 'Skill-3,Group,Test two,Test two,two'], 'row 3'],
            'short row' => [[$ok, 'Skill-3,Group,Test two'], 'row 3'],
        ];
    }

    /** @param  list<string>  $lines */
    #[DataProvider('badFiles')]
    public function test_a_bad_row_stops_the_whole_seed_names_the_row_and_writes_nothing(array $lines, string $row): void
    {
        $this->empty('Skill-3');
        $this->empty('Skill-4');
        $before = $this->snapshot();

        try {
            app(AssessmentSchemeSeeder::class)->skillContent($this->fileOf([...$lines, 'Skill-4,Group,Test four,Test four,1']));
            $this->fail('Expected the seed to stop.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($row, $e->getMessage());
            $this->assertStringNotContainsString('Test', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_wrong_header_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        app(AssessmentSchemeSeeder::class)->skillContent($this->fileOf(['Skill-3,Group,Test one,Test one,1'], 'track,category,name,label,sort'));
    }

    public function test_competency_and_category_rows_cannot_be_edited_or_deleted(): void
    {
        $competency = SchemeSkillCompetency::firstOrFail();
        $category = SchemeSkillCategory::firstOrFail();

        foreach ([fn () => $competency->update(['report_label' => 'x']), fn () => $competency->delete(), fn () => $category->update(['name' => 'x']), fn () => $category->delete()] as $change) {
            try {
                $change();
                $this->fail('Expected a refusal.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
