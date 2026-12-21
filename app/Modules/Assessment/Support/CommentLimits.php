<?php

namespace App\Modules\Assessment\Support;

use Illuminate\Validation\Rule;

/**
 * Every length limit for comments, in one place. Minimums apply when a person writes a comment,
 * never to imported rows, so nothing here is checked on read.
 */
class CommentLimits
{
    /** Primary: copied from the primary Apps Script (REMARK_MIN_LEN, REMARK_MAX_LEN). */
    public const OVERALL_MIN_PRIMARY = 10;

    public const OVERALL_MAX_PRIMARY = 500;

    /** Secondary: not blank. v1 had no limit; this ceiling is for the owner to confirm. */
    public const OVERALL_MIN_SECONDARY = 1;

    public const OVERALL_MAX_SECONDARY = 1000;

    /** Strengths, areas for improvement and the auto comment. */
    public const FIELD_MAX = 500;

    public const CODES_MAX = 20;

    public const CODE_LENGTH = 30;

    /** @return array{0: int, 1: int} minimum and maximum characters of the whole-report comment */
    public static function overall(string $level): array
    {
        return $level === 'primary'
            ? [self::OVERALL_MIN_PRIMARY, self::OVERALL_MAX_PRIMARY]
            : [self::OVERALL_MIN_SECONDARY, self::OVERALL_MAX_SECONDARY];
    }

    /**
     * Validation rules for the text fields of one comment cell, under the given key prefix (for example "cells.*.").
     *
     * @return array<string, list<string>>
     */
    public static function fieldRules(string $prefix = ''): array
    {
        return [
            $prefix.'strengths' => ['nullable', 'string', 'max:'.self::FIELD_MAX],
            $prefix.'areas_for_improvement' => ['nullable', 'string', 'max:'.self::FIELD_MAX],
            $prefix.'auto_comment' => ['nullable', 'string', 'max:'.self::FIELD_MAX],
            $prefix.'framework_codes' => ['nullable', 'array', 'max:'.self::CODES_MAX],
            $prefix.'framework_codes.*' => ['string', 'max:'.self::CODE_LENGTH],
            $prefix.'comment_rule_id' => ['nullable', 'integer', Rule::exists('comment_rules', 'id')->where('is_active', true)],
        ];
    }

    /**
     * The whole-report comment rules for one level, under the given key prefix.
     *
     * @return array<string, list<string>>
     */
    public static function overallRules(string $level, string $prefix = ''): array
    {
        [$min, $max] = self::overall($level);

        return [$prefix.'class_teacher_notes' => ['required', 'string', 'min:'.$min, 'max:'.$max]] + self::fieldRules($prefix);
    }
}
