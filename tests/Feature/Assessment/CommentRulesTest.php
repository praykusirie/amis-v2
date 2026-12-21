<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Actions\StoreCommentRuleAction;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Support\CommentLimits;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class CommentRulesTest extends TestCase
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

    /** @return array{grade_scale_id: int, grade_label: string, template_text: string} */
    private function data(GradeScale $scale, string $text = '[FAKE] {name} achieved {grade} in {subject}.'): array
    {
        return ['grade_scale_id' => $scale->id, 'grade_label' => $scale->bands->first()->label, 'template_text' => $text];
    }

    private function store(array $data, $actor, ?CommentRule $rule = null): CommentRule
    {
        return app(StoreCommentRuleAction::class)->execute($data, $actor, $rule);
    }

    public function test_a_head_creates_a_rule_for_a_band_of_a_scale_in_their_section(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');

        $rule = $this->store($this->data($this->primaryScale), $head);

        $this->assertSame($this->primaryScale->bands->first()->label, $rule->grade_label);
        $this->assertTrue($rule->is_active);
        $this->assertSame($head->id, $rule->created_by);
    }

    public function test_a_second_rule_for_the_same_band_is_refused(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $this->store($this->data($this->primaryScale), $head);

        $this->expectException(ValidationException::class);
        $this->store($this->data($this->primaryScale, 'Another {name}.'), $head);
    }

    public function test_the_grade_must_be_a_band_of_the_scale(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');

        $this->expectException(ValidationException::class);
        $this->store(['grade_label' => 'ZZ'] + $this->data($this->primaryScale), $head);
    }

    public function test_unknown_placeholders_and_angle_brackets_are_refused(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');

        foreach (['{student} did well', 'Hello {NAME}', '<b>{name}</b> did well', '{name} > average', ''] as $bad) {
            try {
                $this->store($this->data($this->primaryScale, $bad), $head);
                $this->fail("Accepted: $bad");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('template_text', $e->errors());
            }
        }
        $this->assertSame(0, CommentRule::count());
    }

    public function test_the_known_placeholders_are_accepted(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');

        $rule = $this->store($this->data($this->primaryScale, '{name} got {grade} in {subject}.'), $head);

        $this->assertSame('{name} got {grade} in {subject}.', $rule->template_text);
    }

    public function test_a_head_cannot_write_rules_for_another_sections_scale_and_a_teacher_cannot_write_any(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $teacher = $this->makeUser('homeroom_teacher', 'primary');

        foreach ([[$head, $this->igcseScale], [$teacher, $this->primaryScale]] as [$user, $scale]) {
            try {
                $this->store($this->data($scale), $user);
                $this->fail('A rule was written without the right.');
            } catch (AuthorizationException) {
                $this->assertSame(0, CommentRule::count());
            }
        }
        $this->assertNotNull($this->store($this->data($this->igcseScale), $this->makeUser('admin')));
    }

    public function test_a_rule_can_be_changed_and_switched_off_and_both_are_audited_with_the_text(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $rule = $this->store($this->data($this->primaryScale), $head);

        $changed = $this->store(['template_text' => 'New wording for {name}.', 'is_active' => false], $head, $rule);

        $this->assertSame('New wording for {name}.', $changed->template_text);
        $this->assertFalse($changed->is_active);
        $events = AuditEvent::where('entity_type', CommentRule::class)->orderBy('id')->get();
        $this->assertSame(['comment_rule.created', 'comment_rule.updated'], $events->pluck('action')->all());
        $this->assertSame('[FAKE] {name} achieved {grade} in {subject}.', $events[1]->before_json['template_text']);
        $this->assertSame('New wording for {name}.', $events[1]->after_json['template_text']);
        $this->assertTrue($events[1]->before_json['is_active']);
        $this->assertFalse($events[1]->after_json['is_active']);
    }

    public function test_a_rule_loaded_fresh_from_the_database_can_be_changed(): void
    {
        // Regression: the policy reads the rule's scale; a rule not made in this request has it unloaded
        // and strict mode refuses a lazy load.
        $head = $this->makeUser('head_of_primary', 'primary');
        $id = $this->store($this->data($this->primaryScale), $head)->id;

        $changed = $this->store(['template_text' => 'Fresh wording for {name}.'], $head, CommentRule::findOrFail($id));

        $this->assertSame('Fresh wording for {name}.', $changed->template_text);
    }

    public function test_a_comment_cannot_point_at_an_inactive_rule(): void
    {
        $rule = CommentRule::factory()->create(['grade_scale_id' => $this->primaryScale->id, 'is_active' => false]);

        $this->assertTrue(validator(['x' => $rule->id], ['x' => CommentLimits::fieldRules('')['comment_rule_id']])->fails());
        $rule->update(['is_active' => true]);
        $this->assertTrue(validator(['x' => $rule->id], ['x' => CommentLimits::fieldRules('')['comment_rule_id']])->passes());
    }
}
