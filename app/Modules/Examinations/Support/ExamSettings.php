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

    /** @return list<string> */
    public static function examTypes(): array
    {
        return self::types('examinations.exam_types', self::DEFAULT_EXAM_TYPES);
    }

    /** @return list<string> extensions, comma separated in the setting */
    private static function types(string $key, string $default): array
    {
        $value = (string) (Setting::where('key', $key)->value('value') ?: $default);

        return array_values(array_filter(array_map(fn (string $t) => strtolower(trim($t)), explode(',', $value))));
    }

    /** @return list<string> */
    public static function worksheetTypes(): array
    {
        return self::types('examinations.worksheet_types', 'pdf,docx,jpg,jpeg,png');
    }

    private static function number(string $key, int $default): int
    {
        $value = (int) Setting::where('key', $key)->value('value');

        return $value > 0 ? $value : $default;
    }
}
