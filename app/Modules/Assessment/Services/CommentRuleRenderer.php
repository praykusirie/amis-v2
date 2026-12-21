<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Assessment\Models\CommentRule;

/**
 * Turns a rule's template into a sentence. The result is plain text, never HTML: values go in as typed
 * (control characters removed), in one pass so a value that looks like a token is not substituted again.
 * Whoever shows the sentence must escape it (React does; the Phase 4 PDF must use e()).
 */
class CommentRuleRenderer
{
    /** v1 had only {name}; it keeps meaning the student's first name. */
    public const TOKENS = ['name', 'subject', 'grade'];

    /** @return list<string> tokens in the template that are not allowed */
    public static function unknownTokens(string $template): array
    {
        preg_match_all('/\{([^{}]*)\}/', $template, $found);

        return array_values(array_unique(array_filter($found[1], fn (string $t) => ! in_array($t, self::TOKENS, true))));
    }

    public function render(CommentRule $rule, string $firstName, string $subject, string $grade): string
    {
        $values = [
            '{name}' => $this->plain($firstName), '{subject}' => $this->plain($subject), '{grade}' => $this->plain($grade),
        ];

        return strtr($rule->template_text, $values);
    }

    /** The sentence for a grade of a scale, or null when no active rule has that label. */
    public function forGrade(int $gradeScaleId, ?string $grade, string $firstName, string $subject): ?string
    {
        if ($grade === null) {
            return null;
        }
        $rule = CommentRule::where(['grade_scale_id' => $gradeScaleId, 'grade_label' => $grade, 'is_active' => true])->first();

        return $rule === null ? null : $this->render($rule, $firstName, $subject, $grade);
    }

    private function plain(string $value): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
    }
}
