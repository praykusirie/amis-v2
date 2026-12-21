<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Services\CommentRuleRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentRenderTest extends TestCase
{
    use RefreshDatabase;

    private function rule(string $text, string $label = 'A', bool $active = true, ?GradeScale $scale = null): CommentRule
    {
        return CommentRule::factory()->create(['grade_scale_id' => ($scale ?? GradeScale::factory()->create())->id, 'grade_label' => $label, 'template_text' => $text, 'is_active' => $active]);
    }

    public function test_it_fills_the_name_subject_and_grade(): void
    {
        $out = (new CommentRuleRenderer)->render($this->rule('{name} achieved {grade} in {subject}.'), 'Amina', 'Physics', 'B');

        $this->assertSame('Amina achieved B in Physics.', $out);
    }

    public function test_values_stay_plain_text_and_are_never_turned_into_html_or_read_as_tokens(): void
    {
        $out = (new CommentRuleRenderer)->render($this->rule('{name} did {subject}.'), '<script>x</script>', '{grade}', 'A');

        $this->assertSame('<script>x</script> did {grade}.', $out);
    }

    public function test_control_characters_are_removed_from_values(): void
    {
        $out = (new CommentRuleRenderer)->render($this->rule('{name}.'), "Ami\x00na\x07", 'x', 'A');

        $this->assertSame('Amina.', $out);
    }

    public function test_unknown_tokens_are_found(): void
    {
        $this->assertSame([], CommentRuleRenderer::unknownTokens('{name} {subject} {grade}'));
        $this->assertSame(['student', 'NAME'], CommentRuleRenderer::unknownTokens('{student} {name} {NAME} {student}'));
    }

    public function test_only_an_active_rule_of_that_scale_and_grade_is_used(): void
    {
        $scale = GradeScale::factory()->create();
        $this->rule('Active {name}.', 'A', true, $scale);
        $this->rule('Off {name}.', 'B', false, $scale);
        $this->rule('Other scale {name}.', 'C');
        $renderer = new CommentRuleRenderer;

        $this->assertSame('Active Amina.', $renderer->forGrade($scale->id, 'A', 'Amina', 'Maths'));
        $this->assertNull($renderer->forGrade($scale->id, 'B', 'Amina', 'Maths'));
        $this->assertNull($renderer->forGrade($scale->id, 'C', 'Amina', 'Maths'));
        $this->assertNull($renderer->forGrade($scale->id, null, 'Amina', 'Maths'));
    }
}
