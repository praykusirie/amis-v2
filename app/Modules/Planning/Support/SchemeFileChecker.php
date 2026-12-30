<?php

namespace App\Modules\Planning\Support;

use App\Modules\Homework\Support\AttachmentChecker;
use finfo;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * The one check for an uploaded scheme file, called from the Form Request AND again from the Action. Extension, size, then the type read from the
 * file's CONTENT. An .xlsx also gets the Office-zip check (no macros, right parts) and a limit on its unpacked size. Word and PDF are refused with advice.
 */
final class SchemeFileChecker
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_UNPACKED = 20 * 1024 * 1024;

    private const CSV_TYPES = ['text/csv', 'text/plain', 'application/csv'];

    /** The reason this file is refused, in words a teacher can act on, or null when it is fine. */
    public static function problem(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return 'The file could not be uploaded. It may be larger than the server allows.';
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['doc', 'docx', 'pdf', 'odt', 'rtf'], true)) {
            return 'Word and PDF files are not supported. Copy the table into Excel or save it as CSV.';
        }
        if (! in_array($ext, ['xlsx', 'csv'], true)) {
            return 'Use an Excel (.xlsx) or CSV file.';
        }
        if ($file->getSize() > self::MAX_BYTES) {
            return 'The file is larger than 5 MB.';
        }
        $path = (string) $file->getRealPath();
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        if ($ext === 'csv') {
            $head = (string) file_get_contents($path, false, null, 0, 8192);

            return in_array($mime, self::CSV_TYPES, true) && ! str_contains($head, "\0")
                ? null : 'The content of this file does not match a CSV file. Save it again as CSV.';
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return 'The content of this file does not match an Excel file. Save it again as .xlsx.';
        }
        $unpacked = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $unpacked += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();
        if ($unpacked > self::MAX_UNPACKED) {
            return 'This Excel file is too large once opened. Remove images and extra sheets, then save it again.';
        }

        return AttachmentChecker::problem($file);
    }
}
