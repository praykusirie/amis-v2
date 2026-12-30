<?php

namespace App\Modules\Examinations\Support;

use App\Modules\Core\Models\Setting;
use App\Modules\Homework\Support\HomeworkLimits;

/** School limits for papers, kept in the settings table so they can change without code. The constants apply while a key is unset. */
final class ExamSettings
{
    public const DEFAULT_MAX_BYTES = 10 * 1024 * 1024;

    public const DEFAULT_MAX_COPIES = 400;

    private const DEFAULT_EXAM_TYPES = 'pdf';

    public static function maxCopies(): int
    {
        return self::number('examinations.max_copies', self::DEFAULT_MAX_COPIES);
    }

    /** The school limit, capped by what this server's PHP really allows. */
    public static function maxBytes(): int
    {
        return (int) min(
            self::number('examinations.max_file_bytes', self::DEFAULT_MAX_BYTES),
            HomeworkLimits::ini('upload_max_filesize') ?? PHP_INT_MAX,
            HomeworkLimits::ini('post_max_size') ?? PHP_INT_MAX,
        );
    }

    /** @return list<string> extensions, comma separated in the setting */
    public static function examTypes(): array
    {
        $value = (string) (Setting::where('key', 'examinations.exam_types')->value('value') ?: self::DEFAULT_EXAM_TYPES);

        return array_values(array_filter(array_map(fn (string $t) => strtolower(trim($t)), explode(',', $value))));
    }

    private static function number(string $key, int $default): int
    {
        $value = (int) Setting::where('key', $key)->value('value');

        return $value > 0 ? $value : $default;
    }
}
