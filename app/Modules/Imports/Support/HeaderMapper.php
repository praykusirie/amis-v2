<?php

namespace App\Modules\Imports\Support;

class HeaderMapper
{
    /**
     * Maps raw column headers to canonical field names.
     *
     * Returns an array of [canonical => original_header] pairs found,
     * and a list of warnings (e.g., full_name split needed).
     *
     * @param  string[]  $headers
     * @return array{canonical: array<string,string>, warnings: string[], unmapped: string[]}
     */
    public static function map(array $headers): array
    {
        $aliases = self::aliases();
        $canonical = [];
        $warnings = [];
        $unmapped = [];

        $headerMap = [];
        foreach ($headers as $h) {
            $headerMap[strtolower(trim($h))] = $h;
        }

        foreach ($aliases as $canonicalKey => $aliasList) {
            foreach ($aliasList as $alias) {
                if (isset($headerMap[strtolower($alias)])) {
                    $canonical[$canonicalKey] = $headerMap[strtolower($alias)];
                    break;
                }
            }
        }

        // full_name triggers a warning: will be split on first space
        if (isset($canonical['full_name']) && ! isset($canonical['first_name']) && ! isset($canonical['last_name'])) {
            $warnings[] = 'Column "full_name" detected: names will be split on the first space for review.';
        }

        // Track columns from the Primary sheet — intentionally ignored
        $ignored = ['track', 'status'];
        foreach ($headers as $h) {
            $lower = strtolower(trim($h));
            if (in_array($lower, $ignored, true)) {
                continue;
            }
            $found = false;
            foreach ($aliases as $aliasList) {
                if (in_array($lower, array_map('strtolower', $aliasList), true)) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $unmapped[] = $h;
            }
        }

        return ['canonical' => $canonical, 'warnings' => $warnings, 'unmapped' => $unmapped];
    }

    /**
     * Extract a row's value by canonical key.
     *
     * @param  array<string,mixed>  $row  raw row keyed by original header
     * @param  array<string,string>  $canonical  map from canonical → original header
     */
    public static function value(array $row, array $canonical, string $key): ?string
    {
        if (! isset($canonical[$key])) {
            return null;
        }
        $v = $row[$canonical[$key]] ?? null;

        return ($v !== null && $v !== '') ? (string) $v : null;
    }

    /** @return array<string,string[]> canonical → list of accepted raw header names */
    private static function aliases(): array
    {
        return [
            'admission_number' => ['admission_number', 'admission_no', 'AdmissionNo'],
            'full_name' => ['full_name'],
            'first_name' => ['first_name', 'FirstName'],
            'last_name' => ['last_name', 'LastName'],
            'date_of_birth' => ['date_of_birth', 'dob', 'DOB'],
            'gender' => ['gender', 'Gender'],
            'nationality' => ['nationality', 'Nationality'],
            'house' => ['house', 'House'],
            'class_name' => ['class_name', 'CurrentClass'],
            'guardian1_name' => ['guardian1_name', 'parent_1_name'],
            'guardian1_phone' => ['guardian1_phone', 'parent_1_phone', 'ParentPhone'],
            'guardian1_whatsapp' => ['guardian1_whatsapp', 'parent_1_whatsapp'],
            'guardian1_email' => ['guardian1_email', 'parent_1_email', 'ParentEmail'],
            'guardian2_name' => ['guardian2_name'],
            'guardian2_phone' => ['guardian2_phone', 'Parent2Phone'],
            'guardian2_email' => ['guardian2_email', 'Parent2Email'],
        ];
    }

    /**
     * Handle Primary-sheet split columns: Parent1FirstName + Parent1LastName → guardian1_name.
     *
     * @param  string[]  $headers
     * @param  array<string,string>  $canonical  (modified in place)
     */
    public static function applyPrimaryCompoundHeaders(array $headers, array &$canonical): void
    {
        $lc = array_map('strtolower', $headers);

        if (! isset($canonical['guardian1_name'])
            && in_array('parent1firstname', $lc, true)
            && in_array('parent1lastname', $lc, true)
        ) {
            $canonical['guardian1_first'] = $headers[array_search('parent1firstname', $lc, true)];
            $canonical['guardian1_last'] = $headers[array_search('parent1lastname', $lc, true)];
        }

        if (! isset($canonical['guardian2_name'])
            && in_array('parent2firstname', $lc, true)
            && in_array('parent2lastname', $lc, true)
        ) {
            $canonical['guardian2_first'] = $headers[array_search('parent2firstname', $lc, true)];
            $canonical['guardian2_last'] = $headers[array_search('parent2lastname', $lc, true)];
        }
    }
}
