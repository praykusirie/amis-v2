<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use Database\Seeders\FakeCommentRulesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class CommentSeedTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    public function test_it_makes_one_clearly_fake_rule_per_band_of_every_scale(): void
    {
        $this->seed(FakeCommentRulesSeeder::class);

        $bands = GradeScale::with('bands')->get()->sum(fn (GradeScale $s) => $s->bands->count());
        $this->assertGreaterThan(0, $bands);
        $this->assertSame($bands, CommentRule::count());
        $this->assertSame(['[FAKE] {name} achieved {grade} in {subject}.'], CommentRule::distinct()->pluck('template_text')->all());
        $this->assertSame(0, CommentRule::where('is_active', false)->count());
    }

    public function test_a_second_run_changes_nothing_an_administrator_edited(): void
    {
        $this->seed(FakeCommentRulesSeeder::class);
        $count = CommentRule::count();
        $edited = CommentRule::first();
        $edited->update(['template_text' => 'School wording for {name}.', 'is_active' => false]);

        $this->seed(FakeCommentRulesSeeder::class);

        $this->assertSame($count, CommentRule::count());
        $this->assertSame('School wording for {name}.', $edited->fresh()->template_text);
        $this->assertFalse($edited->fresh()->is_active);
    }
}
