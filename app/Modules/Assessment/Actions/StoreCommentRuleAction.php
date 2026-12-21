<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Services\CommentRuleRenderer;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StoreCommentRuleAction
{
    /**
     * Creates a rule for a band of a grade scale, or changes one (its text, or switched on or off). Rules are school
     * wording, not personal data, so the audit row keeps the full text before and after.
     *
     * @param  array{grade_scale_id?: int|string, grade_label?: string, template_text: string, is_active?: bool}  $data
     */
    public function execute(array $data, User $actor, ?CommentRule $rule = null): CommentRule
    {
        $scale = GradeScale::with('bands')->findOrFail((int) ($rule !== null ? $rule->grade_scale_id : $data['grade_scale_id']));
        $rule === null
            ? Gate::forUser($actor)->authorize('create', [CommentRule::class, Section::findOrFail($scale->sectionId())])
            : Gate::forUser($actor)->authorize('update', $rule);

        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $data['template_text']));
        if ($text === '' || mb_strlen($text) > 500) {
            $this->refuse('template_text', 'Write the comment, up to 500 characters.');
        }
        if (preg_match('/[<>]/', $text) === 1) {
            $this->refuse('template_text', 'The comment cannot contain < or >.');
        }
        if (($unknown = CommentRuleRenderer::unknownTokens($text)) !== []) {
            $this->refuse('template_text', 'Unknown placeholder {'.$unknown[0].'}. Use {name}, {subject} or {grade}.');
        }

        return DB::transaction(function () use ($data, $actor, $rule, $scale, $text): CommentRule {
            $label = (string) ($rule !== null ? $rule->grade_label : $data['grade_label']);
            if (! $scale->bands->contains('label', $label)) {
                $this->refuse('grade_label', 'That grade is not a band of this scale.');
            }

            if ($rule === null) {
                if (CommentRule::where(['grade_scale_id' => $scale->id, 'grade_label' => $label])->lockForUpdate()->exists()) {
                    $this->refuse('grade_label', 'This grade already has a comment rule. Change that one.');
                }
                try {
                    $created = CommentRule::create([
                        'grade_scale_id' => $scale->id, 'grade_label' => $label, 'template_text' => $text,
                        'is_active' => (bool) ($data['is_active'] ?? true), 'created_by' => $actor->id, 'updated_by' => $actor->id,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Two people added this grade at the same moment; the key stopped the second.
                    $this->refuse('grade_label', 'This grade already has a comment rule. Change that one.');
                }
                AuditService::log($actor, 'comment_rule.created', CommentRule::class, $created->id, null, $this->snapshot($created));

                return $created;
            }

            $rule = CommentRule::whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($rule);
            $rule->forceFill(['template_text' => $text, 'is_active' => (bool) ($data['is_active'] ?? $rule->is_active), 'updated_by' => $actor->id])->save();
            AuditService::log($actor, 'comment_rule.updated', CommentRule::class, $rule->id, $before, $this->snapshot($rule));

            return $rule;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(CommentRule $rule): array
    {
        return $rule->only(['grade_scale_id', 'grade_label', 'template_text', 'is_active']);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
