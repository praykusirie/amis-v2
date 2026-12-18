<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Subject;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class CpaSeedTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const CRITERIA = [
        'Music' => [
            ['Rhythm & Timing', 'Ability to keep time, follow the beat, and perform with steady rhythm'],
            ['Expression & Creativity', 'Demonstrates emotion, musicality, and creative interpretation'],
            ['Participation & Engagement', 'Enthusiasm, willingness to perform, and active involvement in music activities'],
        ],
        'Art' => [
            ['Technique & Skills', 'Use of materials, tools, and artistic techniques appropriately'],
            ['Creativity & Imagination', 'Originality, innovative ideas, and personal expression'],
            ['Effort & Presentation', 'Care, attention to detail, and completeness of artwork'],
        ],
        'PE' => [
            ['Motor Skills & Coordination', 'Demonstrates control, balance, agility, and coordination in physical activities'],
            ['Participation & Effort', 'Actively engages in PE lessons, shows enthusiasm, and gives consistent effort'],
            ['Teamwork & Sportsmanship', 'Works well with peers, follows rules, and demonstrates fair play'],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    private function cpaVersions()
    {
        return SchemeVersion::where('assessment_scheme_id', $this->schemeNamed('Primary CPA')->id)->orderBy('version');
    }

    private function emptyTheLatestVersion(): SchemeVersion
    {
        $version = $this->cpaVersions()->get()->last();
        // The builder skips the model's refusal: this recreates the state before 3.5b.
        DB::table('scheme_cpa_criteria')->where('scheme_version_id', $version->id)->delete();
        DB::table('scheme_subject_year_groups')->where('scheme_version_id', $version->id)->delete();

        return $version;
    }

    public function test_music_art_and_pe_are_cpa_subjects_of_the_primary_section(): void
    {
        $subjects = Subject::with('section')->whereIn('name', ['Music', 'Art', 'PE'])->get();

        $this->assertCount(3, $subjects);
        foreach ($subjects as $subject) {
            $this->assertSame(['primary', 'CPA', false, true], [$subject->section->code, $subject->subject_type, (bool) $subject->is_optional, (bool) $subject->is_active]);
        }
    }

    public function test_each_subject_has_its_three_criteria_with_the_printed_descriptions_in_order(): void
    {
        $version = $this->cpaVersions()->firstOrFail();

        foreach (self::CRITERIA as $subject => $expected) {
            $rows = SchemeCpaCriterion::where('scheme_version_id', $version->id)->where('subject_id', Subject::where('name', $subject)->value('id'))->orderBy('sort')->get();
            $this->assertSame($expected, $rows->map(fn ($r) => [$r->name, $r->description])->all(), $subject);
            $this->assertSame([1, 2, 3], $rows->pluck('sort')->map(fn ($n) => (int) $n)->all());
        }
        $this->assertSame(9, SchemeCpaCriterion::where('scheme_version_id', $version->id)->count());
    }

    public function test_music_is_offered_to_years_3_to_6_and_art_and_pe_to_years_1_to_6(): void
    {
        $version = $this->cpaVersions()->firstOrFail();
        $offered = fn (string $name) => SchemeSubjectYearGroup::where('scheme_version_id', $version->id)
            ->where('subject_id', Subject::where('name', $name)->value('id'))->with('yearGroup')->get()->map(fn ($r) => $r->yearGroup->name)->sort()->values()->all();

        $this->assertSame(['Year 3', 'Year 4', 'Year 5', 'Year 6'], $offered('Music'));
        $this->assertSame(['Year 1', 'Year 2', 'Year 3', 'Year 4', 'Year 5', 'Year 6'], $offered('Art'));
        $this->assertSame($offered('Art'), $offered('PE'));
    }

    public function test_running_the_seeder_again_adds_nothing(): void
    {
        $before = [SchemeCpaCriterion::count(), SchemeSubjectYearGroup::count(), $this->cpaVersions()->count(), Subject::count()];

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame($before, [SchemeCpaCriterion::count(), SchemeSubjectYearGroup::count(), $this->cpaVersions()->count(), Subject::count()]);
    }

    public function test_an_empty_version_nothing_points_at_is_filled_in_place(): void
    {
        $version = $this->emptyTheLatestVersion();
        DB::table('level_term_schemes')->where('scheme_version_id', $version->id)->delete();

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame(1, $this->cpaVersions()->count());
        $this->assertSame(9, SchemeCpaCriterion::where('scheme_version_id', $version->id)->count());
    }

    public function test_when_a_term_link_already_points_at_the_empty_version_a_version_2_is_made_instead(): void
    {
        $version = $this->emptyTheLatestVersion();
        // The current term's links, as the release left them, point at version 1.
        Artisan::call('assessment:create-term-links');
        $links = LevelTermScheme::where('scheme_version_id', $version->id)->where('entry_kind', 'cpa')->orderBy('id')->get();
        $this->assertGreaterThan(1, $links->count());
        [$locked, $link] = [$links[0], $links[1]];
        LevelTermScheme::whereKey($locked->id)->update(['locked_at' => now()]);

        $this->seed(AssessmentSchemeSeeder::class);

        $versions = $this->cpaVersions()->get();
        $this->assertSame([1, 2], $versions->pluck('version')->map(fn ($n) => (int) $n)->all());
        $this->assertSame(0, SchemeCpaCriterion::where('scheme_version_id', $version->id)->count(), 'version 1 is never edited');
        $this->assertSame(9, SchemeCpaCriterion::where('scheme_version_id', $versions[1]->id)->count());
        $this->assertSame(16, SchemeSubjectYearGroup::where('scheme_version_id', $versions[1]->id)->count());
        $this->assertSame($version->rating_scale_id, $versions[1]->rating_scale_id);
        // The unlocked default link follows the new version; the locked one stays where it is.
        $this->assertSame($versions[1]->id, $link->fresh()->scheme_version_id);
        $this->assertSame($version->id, $locked->fresh()->scheme_version_id);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_links_moved')->count());
        $this->assertSame($links->count() - 1, LevelTermScheme::where('scheme_version_id', $versions[1]->id)->count());
    }

    public function test_a_numeric_subject_with_a_cpa_name_stops_the_seeder(): void
    {
        Subject::where('name', 'Art')->update(['subject_type' => 'Academic']);

        $this->expectException(\RuntimeException::class);
        $this->seed(AssessmentSchemeSeeder::class);
    }

    public function test_a_newer_version_made_by_an_admin_is_left_alone(): void
    {
        $version = $this->emptyTheLatestVersion();
        $admin = $this->makeUser('admin');
        $mine = SchemeVersion::create([
            'assessment_scheme_id' => $version->assessment_scheme_id, 'version' => 2, 'rating_scale_id' => $version->rating_scale_id,
            'rounding_steps' => $version->rounding_steps, 'window_rule' => $version->window_rule, 'created_by' => $admin->id,
        ]);

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame(2, $this->cpaVersions()->count());
        $this->assertSame(0, SchemeCpaCriterion::where('scheme_version_id', $mine->id)->count());
    }
}
