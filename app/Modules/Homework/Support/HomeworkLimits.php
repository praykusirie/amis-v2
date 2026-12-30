<?php

namespace App\Modules\Homework\Support;

/** The upload limits: the school's own (5 MB a file, 15 MB a post, 5 files) capped by what this server's PHP really allows. */
final class HomeworkLimits
{
    public const FILE_BYTES = 5 * 1024 * 1024;

    public const POST_BYTES = 15 * 1024 * 1024;

    public const MAX_FILES = 5;

    /** An ini size ("8M", "512K", "0" or "-1" for no limit) in bytes, or null when there is no limit. */
    public static function ini(string $key): ?int
    {
        $bytes = ini_parse_quantity((string) ini_get($key));

        return $bytes > 0 ? $bytes : null;
    }

    public static function perFile(): int
    {
        return (int) min(self::FILE_BYTES, self::ini('upload_max_filesize') ?? PHP_INT_MAX, self::ini('post_max_size') ?? PHP_INT_MAX);
    }

    public static function perPost(): int
    {
        return (int) min(self::POST_BYTES, self::ini('post_max_size') ?? PHP_INT_MAX);
    }

    public static function mb(int $bytes): string
    {
        $mb = $bytes / 1048576;

        return rtrim(rtrim(number_format($mb, 1), '0'), '.');
    }

    /** @return array{per_file_mb: string, per_post_mb: string, max_files: int, types: string, text: string} */
    public static function describe(): array
    {
        $file = self::mb(self::perFile());
        $post = self::mb(self::perPost());

        return [
            'per_file_mb' => $file, 'per_post_mb' => $post, 'max_files' => self::MAX_FILES, 'types' => 'PDF, DOCX, XLSX, PPTX, JPG, PNG',
            'text' => "Your server allows up to {$file} MB per file and {$post} MB per post.",
        ];
    }

    public static function tooLargeMessage(): string
    {
        return 'The files were too big to upload. '.self::describe()['text'].' Remove or shrink a file and try again.';
    }
}
