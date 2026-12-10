<?php

namespace App\Modules\Imports\Support;

class StaffHeaderMapper
{
    /**
     * Maps raw column headers to canonical staff field names.
     *
     * Supports three layouts:
     *  - v2:      full_name, email, phone, job_title, department, employment_type, role, sections,
     *             homeroom_class, assistant_class, active
     *  - v1:      FullName, SchoolEmail  (same as primary staff tab)
     *  - primary: SchoolEmail, FullName, IsAdmin, IsHomeroom, HomeroomClass, AssistantClass, IsCPA, Active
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

        // Track explicitly ignored columns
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
     * @param  array<string,mixed>  $row
     * @param  array<string,string>  $canonical
     */
    public static function value(array $row, array $canonical, string $key): ?string
    {
        if (! isset($canonical[$key])) {
            return null;
        }
        $v = $row[$canonical[$key]] ?? null;

        return ($v !== null && $v !== '') ? (string) $v : null;
    }

    /** @return array<string,string[]> canonical → accepted raw header names */
    private static function aliases(): array
    {
        return [
            'full_name' => ['full_name', 'FullName', 'name'],
            'email' => ['email', 'SchoolEmail', 'school_email'],
            'phone' => ['phone'],
            'job_title' => ['job_title'],
            'department' => ['department'],
            'employment_type' => ['employment_type'],
            'role' => ['role', 'roles'],
            'sections' => ['sections', 'section'],
            'homeroom_class' => ['homeroom_class', 'HomeroomClass'],
            'assistant_class' => ['assistant_class', 'AssistantClass'],
            'active' => ['active', 'Active'],
            'is_admin' => ['IsAdmin', 'is_admin'],
            'is_homeroom' => ['IsHomeroom', 'is_homeroom'],
            'is_cpa' => ['IsCPA', 'is_cpa'],
        ];
    }
}
