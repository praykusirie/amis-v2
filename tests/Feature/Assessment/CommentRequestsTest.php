<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Http\Requests\SaveCommentRuleRequest;
use App\Modules\Assessment\Http\Requests\SaveReportCommentsRequest;
use App\Modules\Assessment\Http\Requests\SaveSubjectCommentsRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** The Form Requests are shape checks only (no routes yet); the level's own limits are the actions' job. */
class CommentRequestsTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    private function fails(string $request, array $data): bool
    {
        return Validator::make($data, (new $request)->rules())->fails();
    }

    private function authorized(string $request, string $role): bool
    {
        $form = new $request;
        $form->setUserResolver(fn () => $this->makeUser($role, 'primary'));

        return $form->authorize();
    }

    public function test_the_class_comment_request_checks_shape_and_the_highest_limit(): void
    {
        $base = ['level_term_id' => 1, 'class_id' => 1, 'cells' => [['student_id' => 1, 'version' => 0, 'class_teacher_notes' => 'Fine text here.']]];

        $this->assertFalse($this->fails(SaveReportCommentsRequest::class, $base));
        $this->assertTrue($this->fails(SaveReportCommentsRequest::class, ['cells' => [['student_id' => 1, 'version' => 0, 'class_teacher_notes' => str_repeat('a', 1001)]]] + $base));
        $this->assertTrue($this->fails(SaveReportCommentsRequest::class, ['cells' => [['student_id' => 1, 'version' => 0]]] + $base));
        $this->assertTrue($this->fails(SaveReportCommentsRequest::class, ['cells' => []] + $base));
    }

    public function test_the_subject_comment_request_checks_shape_and_field_limits(): void
    {
        $base = ['level_term_id' => 1, 'class_id' => 1, 'subject_id' => 1, 'cells' => [['student_id' => 1, 'version' => 0, 'strengths' => 'Fine.']]];

        $this->assertFalse($this->fails(SaveSubjectCommentsRequest::class, $base));
        $this->assertTrue($this->fails(SaveSubjectCommentsRequest::class, ['cells' => [['student_id' => 1, 'version' => 0, 'strengths' => str_repeat('a', 501)]]] + $base));
        $this->assertTrue($this->fails(SaveSubjectCommentsRequest::class, ['subject_id' => null] + $base));
    }

    public function test_the_rule_request_checks_shape(): void
    {
        $base = ['grade_scale_id' => 1, 'grade_label' => 'A', 'template_text' => '{name} did well.'];

        $this->assertFalse($this->fails(SaveCommentRuleRequest::class, $base));
        $this->assertTrue($this->fails(SaveCommentRuleRequest::class, ['grade_label' => 'TOOLONG'] + $base));
        $this->assertTrue($this->fails(SaveCommentRuleRequest::class, ['template_text' => str_repeat('a', 501)] + $base));
    }

    public function test_requests_authorize_on_the_same_permissions_as_the_actions(): void
    {
        $this->assertTrue($this->authorized(SaveReportCommentsRequest::class, 'homeroom_teacher'));
        $this->assertFalse($this->authorized(SaveReportCommentsRequest::class, 'accountant'));
        $this->assertTrue($this->authorized(SaveCommentRuleRequest::class, 'head_of_primary'));
        $this->assertFalse($this->authorized(SaveCommentRuleRequest::class, 'homeroom_teacher'));
    }
}
