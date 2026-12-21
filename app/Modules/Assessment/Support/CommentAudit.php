<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SubjectComment;

/**
 * What the audit log keeps of a comment: ids, version, which fields are filled and how long they are.
 * Never the text: a comment can name a child's health, behaviour or family, and audit rows are read and kept for longer.
 */
class CommentAudit
{
    private const TEXT_FIELDS = ['class_teacher_notes', 'auto_comment', 'strengths', 'areas_for_improvement'];

    /** @return array<string, mixed> */
    public static function payload(ReportComment|SubjectComment $row): array
    {
        $filled = [];
        $lengths = [];
        foreach (self::TEXT_FIELDS as $field) {
            if (! array_key_exists($field, $row->getAttributes())) {
                continue;
            }
            $text = (string) $row->getAttribute($field);
            $filled[$field] = trim($text) !== '';
            $lengths[$field] = mb_strlen($text);
        }
        $filled['framework_codes'] = ! empty($row->framework_codes);

        return array_filter([
            'student_id' => $row->student_id, 'subject_id' => $row->getAttributes()['subject_id'] ?? null, 'level_term_id' => $row->level_term_id,
            'version' => $row->version, 'comment_rule_id' => $row->comment_rule_id, 'filled' => $filled, 'lengths' => $lengths,
        ], fn ($v) => $v !== null);
    }
}
