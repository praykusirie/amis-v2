<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Core\Models\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The comment rules screen (3.6b): create, edit, switch off; never delete. Fake wording only. */
class CommentRuleScreenTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private GradeScale $primaryScale;

    private GradeScale $igcseScale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primaryScale = $this->scaleOf('primary');
        $this->igcseScale = $this->scaleOf('igcse');
    }

    private function scaleOf(string $section): GradeScale
    {
        return GradeScale::with('bands')->where('section_id', Section::where('code', $section)->value('id'))->orderByDesc('version')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function body(GradeScale $scale, string $text = '[FAKE] {name} did well in {subject}.'): array
    {
        return ['grade_scale_id' => $scale->id, 'grade_label' => $scale->bands->first()->label, 'template_text' => $text];
    }

    public function test_r1_a_head_sees_the_scales_of_their_own_section_with_each_grade_and_its_rule(): void
    {
        $label = $this->primaryScale->bands->sortByDesc('min_score')->first()->label; // the screen lists the top grade first
        CommentRule::factory()->create(['grade_scale_id' => $this->primaryScale->id, 'grade_label' => $label, 'template_text' => '[FAKE] one', 'is_active' => false]);

        $page = $this->actingAs($this->makeUser('head_of_primary', 'primary'))->get('/assessment/comment-rules')->assertOk()->viewData('page')['props'];

        $this->assertSame([$this->primaryScale->id], array_column($page['scales'], 'id'), 'no secondary scale for a primary head');
        $first = $page['scales'][0]['grades'][0];
        $this->assertSame([$label, '[FAKE] one', false], [$first['label'], $first['rule']['template_text'], $first['rule']['is_active']]);
        $this->assertNull($page['scales'][0]['grades'][1]['rule'], 'a grade without a rule shows no rule');
    }

    public function test_r1_a_head_creates_edits_and_switches_a_rule_off(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');

        $this->actingAs($head)->post('/assessment/comment-rules', $this->body($this->primaryScale))->assertSessionHasNoErrors()->assertSessionHas('message');
        $rule = CommentRule::firstOrFail();
        $this->assertTrue($rule->is_active);

        $this->actingAs($head)->put("/assessment/comment-rules/{$rule->id}", ['template_text' => '[FAKE] changed {name}.', 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('[FAKE] changed {name}.', $rule->fresh()->template_text);

        $this->actingAs($head)->put("/assessment/comment-rules/{$rule->id}", ['template_text' => '[FAKE] changed {name}.', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($rule->fresh()->is_active);
        $this->assertSame(1, CommentRule::count(), 'switched off, not deleted');
    }

    public function test_r1_there_is_no_way_to_delete_a_rule(): void
    {
        $delete = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'assessment/comment-rules') && in_array('DELETE', $r->methods(), true));

        $this->assertCount(0, $delete);
    }

    public function test_r2_a_rule_with_angle_brackets_or_an_unknown_placeholder_is_refused_next_to_the_field(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');

        $this->actingAs($head)->post('/assessment/comment-rules', $this->body($this->primaryScale, 'Well done <b>{name}</b>'))->assertSessionHasErrors('template_text');
        $this->actingAs($head)->post('/assessment/comment-rules', $this->body($this->primaryScale, 'Well done {nickname}'))->assertSessionHasErrors('template_text');
        $this->assertSame(0, CommentRule::count());
    }

    public function test_a_second_rule_for_a_grade_is_refused(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $this->actingAs($head)->post('/assessment/comment-rules', $this->body($this->primaryScale));

        $this->actingAs($head)->post('/assessment/comment-rules', $this->body($this->primaryScale, 'Another {name}.'))->assertSessionHasErrors('grade_label');
        $this->assertSame(1, CommentRule::count());
    }

    public function test_a_head_cannot_write_or_change_rules_of_another_section(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $other = CommentRule::factory()->create(['grade_scale_id' => $this->igcseScale->id, 'grade_label' => $this->igcseScale->bands->first()->label]);

        $this->actingAs($head)->post('/assessment/comment-rules', $this->body($this->igcseScale))->assertForbidden();
        $this->actingAs($head)->put("/assessment/comment-rules/{$other->id}", ['template_text' => 'Hijack {name}', 'is_active' => true])->assertForbidden();
        $this->assertSame('[FAKE] {name} achieved {grade} in {subject}.', $other->fresh()->template_text);
    }

    public function test_people_without_the_rules_permission_cannot_open_or_write(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'primary');

        $this->actingAs($teacher)->get('/assessment/comment-rules')->assertForbidden();
        $this->actingAs($teacher)->post('/assessment/comment-rules', $this->body($this->primaryScale))->assertForbidden();
        $this->assertSame(0, CommentRule::count());
    }
}
