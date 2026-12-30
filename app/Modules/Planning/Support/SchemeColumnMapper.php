<?php

namespace App\Modules\Planning\Support;

/** Matches the column names teachers already use (secondary and primary) to the scheme fields. Every column is used once; the teacher can change any match. */
final class SchemeColumnMapper
{
    /** field => the label shown on the mapping screen */
    public const FIELDS = [
        'week' => 'Week', 'day' => 'Day', 'topic' => 'Topic', 'subtopic' => 'Subtopic', 'objective' => 'Objective', 'activities' => 'Activities',
        'resources' => 'Resources', 'assessment_notes' => 'Assessment notes', 'reflection' => 'Remarks', 'type' => 'Row type (optional)',
    ];

    /** Checked in this order, so "Subtopic" is not taken as "Topic". field => words that appear in the normalised header. */
    private const WORDS = [
        'subtopic' => ['subtopic'], 'topic' => ['topic', 'unit'], 'objective' => ['objective'], 'resources' => ['resource', 'material', 'reference'],
        'activities' => ['activit'], 'assessment_notes' => ['assess'], 'reflection' => ['remark', 'reflection'], 'week' => ['week'], 'type' => ['rowtype', 'type'],
    ];

    /**
     * @param  list<string>  $headers
     * @return array<string, int|null> field => column index
     */
    public static function auto(array $headers): array
    {
        $map = array_fill_keys(array_keys(self::FIELDS), null);
        $taken = [];
        $norm = array_map(fn (string $h) => (string) preg_replace('/[^a-z0-9]/', '', strtolower($h)), $headers);

        foreach ($norm as $i => $h) {
            if ($h === 'day' || $h === 'days') {
                $map['day'] = $i;
                $taken[$i] = true;
                break;
            }
        }
        foreach (self::WORDS as $field => $words) {
            foreach ($norm as $i => $h) {
                if (isset($taken[$i])) {
                    continue;
                }
                foreach ($words as $w) {
                    if (str_contains($h, $w)) {
                        $map[$field] = $i;
                        $taken[$i] = true;
                        break 2;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Only known fields, only columns that exist.
     *
     * @param  array<mixed>  $input
     * @return array<string, int|null>
     */
    public static function sanitize(array $input, int $columns): array
    {
        $map = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $v = $input[$field] ?? null;
            $map[$field] = (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v < $columns ? (int) $v : null;
        }

        return $map;
    }
}
