<?php

namespace App\Modules\Imports\Support;

/**
 * Parses v1 teaching-load subject cells and teacher names.
 *
 * Cell format: "<Subject> Year <N> [<streams>]" or "<Subject> <N><stream>"
 * Examples:
 *   "Science year 9A"           → subject: Science,    year: 9,  streams: [A]
 *   "Chemistry Year 10 A&B"     → subject: Chemistry,  year: 10, streams: [A, B]
 *   "Swahili 8B"                → subject: Swahili,    year: 8,  streams: [B]
 *   "Statistics Year 12 & 13"   → subject: Statistics, years: [12, 13], streams: []  (all)
 *   "English Year 7"            → subject: English,    year: 7,  streams: []  (all)
 */
class TeachingLoadCellParser
{
    /** Honorifics stripped from teacher names. */
    private const HONORIFICS = ['Mr.', 'Mrs.', 'Ms.', 'Miss', 'Dr.', 'Prof.', 'Coach', 'Rev.', 'Sir'];

    /**
     * Strip honorifics and trailing bracket notes from a teacher name.
     */
    public static function stripHonorifics(string $name): string
    {
        $name = trim($name);

        // Strip trailing bracket note, e.g. "John Smith (Part-time)"
        $name = preg_replace('/\s*\([^)]*\)\s*$/', '', $name) ?? $name;

        foreach (self::HONORIFICS as $h) {
            $pattern = '/^'.preg_quote($h, '/').'\s+/i';
            $name = preg_replace($pattern, '', $name) ?? $name;
        }

        return trim($name);
    }

    /**
     * Whether the S/N cell value starts a new teacher block (numeric value).
     */
    public static function isNewBlock(?string $serialValue): bool
    {
        if ($serialValue === null || $serialValue === '') {
            return false;
        }

        return is_numeric(trim($serialValue));
    }

    /**
     * Parse a subject+class cell into one or more (year_number, streams) expansions.
     *
     * Returns null if the cell cannot be parsed (no year/class info).
     *
     * @return array{subject: string, expansions: array<array{year: int, streams: string[]}>}|null
     */
    public static function parseSubjectCell(string $cell): ?array
    {
        $cell = trim($cell);
        if ($cell === '') {
            return null;
        }

        // Pattern 1: "Subject Year N & M"  (two-year expansion, all streams each)
        if (preg_match('/^(.+?)\s+[Yy]ear\s+(\d+)\s*[&]\s*(\d+)\s*$/', $cell, $m)) {
            return [
                'subject' => trim($m[1]),
                'expansions' => [
                    ['year' => (int) $m[2], 'streams' => []],
                    ['year' => (int) $m[3], 'streams' => []],
                ],
            ];
        }

        // Pattern 2: "Subject Year N X&Y" or "Subject Year N X" (stream attached with/without space)
        //   e.g. "Chemistry Year 10 A&B", "Science year 9A"
        if (preg_match('/^(.+?)\s+[Yy]ear\s+(\d+)\s*([A-Za-z][&+\/,\s]*[A-Za-z]*)\s*$/', $cell, $m)) {
            $subject = trim($m[1]);
            $year = (int) $m[2];
            $streamsRaw = $m[3];
            $streams = self::expandStreams($streamsRaw);
            if (empty($streams)) {
                // No parseable stream letter — treat as all streams
                return ['subject' => $subject, 'expansions' => [['year' => $year, 'streams' => []]]];
            }

            return ['subject' => $subject, 'expansions' => [['year' => $year, 'streams' => $streams]]];
        }

        // Pattern 3: "Subject Year N"  (all streams)
        if (preg_match('/^(.+?)\s+[Yy]ear\s+(\d+)\s*$/', $cell, $m)) {
            return [
                'subject' => trim($m[1]),
                'expansions' => [['year' => (int) $m[2], 'streams' => []]],
            ];
        }

        // Pattern 4: "Subject NX" or "Subject NX&Y"  (compact — no "Year" keyword)
        //   e.g. "Swahili 8B", "English 9A&B"
        if (preg_match('/^(.+?)\s+(\d+)([A-Za-z][&+\/,A-Za-z]*)\s*$/', $cell, $m)) {
            $streams = self::expandStreams($m[3]);
            if (! empty($streams)) {
                return [
                    'subject' => trim($m[1]),
                    'expansions' => [['year' => (int) $m[2], 'streams' => $streams]],
                ];
            }
        }

        // Pattern 5: "Subject N"  (compact, all streams)
        if (preg_match('/^(.+?)\s+(\d+)\s*$/', $cell, $m)) {
            return [
                'subject' => trim($m[1]),
                'expansions' => [['year' => (int) $m[2], 'streams' => []]],
            ];
        }

        return null;
    }

    /**
     * Parse a stream string like "A&B", "A/B", "A, B" into ["A", "B"].
     *
     * @return string[]
     */
    public static function expandStreams(string $raw): array
    {
        // Split by any non-alpha separator
        $parts = preg_split('/[^A-Za-z]+/', trim($raw)) ?: [];
        $streams = [];
        foreach ($parts as $part) {
            $part = strtoupper(trim($part));
            if (strlen($part) === 1 && ctype_alpha($part)) {
                $streams[] = $part;
            }
        }

        return array_unique($streams);
    }
}
