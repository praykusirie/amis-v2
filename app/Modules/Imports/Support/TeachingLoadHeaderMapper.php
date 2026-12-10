<?php

namespace App\Modules\Imports\Support;

class TeachingLoadHeaderMapper
{
    public const LAYOUT_PRIMARY = 'primary';

    public const LAYOUT_V1 = 'v1';

    public const LAYOUT_UNKNOWN = 'unknown';

    /**
     * Detect the layout and map headers.
     *
     * Primary layout: TeacherEmail, SubjectName, ClassName
     * v1 layout:      S/N, TEACHERS NAME, SUBJECTS
     *
     * @param  string[]  $headers
     * @return array{layout: string, canonical: array<string,string>, warnings: string[]}
     */
    public static function detect(array $headers): array
    {
        $lc = array_map(fn ($h) => strtolower(trim($h)), $headers);
        $headerMap = [];
        foreach ($headers as $h) {
            $headerMap[strtolower(trim($h))] = $h;
        }

        // Primary layout: requires TeacherEmail + SubjectName + ClassName
        $primaryKeys = ['teacheremail', 'subjectname', 'classname'];
        if (count(array_intersect($lc, $primaryKeys)) === 3) {
            return [
                'layout' => self::LAYOUT_PRIMARY,
                'canonical' => [
                    'teacher_email' => $headerMap['teacheremail'],
                    'subject_name' => $headerMap['subjectname'],
                    'class_name' => $headerMap['classname'],
                ],
                'warnings' => [],
            ];
        }

        // v1 layout: requires TEACHERS NAME + SUBJECTS (S/N is optional)
        $v1TeacherKeys = ['teachers name', 'teacher name', 'teachers_name'];
        $v1SubjectKeys = ['subjects', 'subject'];
        $foundTeacher = collect($lc)->first(fn ($h) => in_array($h, $v1TeacherKeys, true));
        $foundSubject = collect($lc)->first(fn ($h) => in_array($h, $v1SubjectKeys, true));

        if ($foundTeacher && $foundSubject) {
            $canonical = [
                'teacher_name' => $headerMap[$foundTeacher],
                'subject_class' => $headerMap[$foundSubject],
            ];
            // S/N if present
            $serialKey = collect($lc)->first(fn ($h) => in_array($h, ['s/n', 's.n', 'sn', '#'], true));
            if ($serialKey) {
                $canonical['serial'] = $headerMap[$serialKey];
            }

            return ['layout' => self::LAYOUT_V1, 'canonical' => $canonical, 'warnings' => []];
        }

        return ['layout' => self::LAYOUT_UNKNOWN, 'canonical' => [], 'warnings' => ['Cannot detect layout: expected TeacherEmail+SubjectName+ClassName (primary) or TEACHERS NAME+SUBJECTS (v1).']];
    }
}
