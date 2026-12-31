<?php

namespace App\Modules\Homework\Support;

use finfo;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * The one check for an uploaded homework file: extension, then the MIME read from the file's CONTENT (never the client's header), then size,
 * then, for Office files, a look inside the zip (right parts present, no macros). Called from the Form Request AND again from the Action.
 */
final class AttachmentChecker
{
    private const OFFICE = 'application/zip';

    /** extension => [accepted server-side MIME types, canonical MIME to store and serve, Office part folder or null] */
    public const TYPES = [
        'pdf' => [['application/pdf'], 'application/pdf', null],
        'jpg' => [['image/jpeg'], 'image/jpeg', null],
        'jpeg' => [['image/jpeg'], 'image/jpeg', null],
        'png' => [['image/png'], 'image/png', null],
        'docx' => [['application/vnd.openxmlformats-officedocument.wordprocessingml.document', self::OFFICE], 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'word/'],
        'xlsx' => [['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', self::OFFICE], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xl/'],
        'pptx' => [['application/vnd.openxmlformats-officedocument.presentationml.presentation', self::OFFICE], 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'ppt/'],
    ];

    /**
     * The reason this file is refused, in words a teacher can act on, or null when it is fine. Homework uses the defaults; other modules
     * pass their own size limit and the extensions (from TYPES) they accept.
     *
     * @param  list<string>|null  $extensions
     */
    public static function problem(UploadedFile $file, ?int $maxBytes = null, ?array $extensions = null): ?string
    {
        $limit = $maxBytes ?? HomeworkLimits::perFile();
        if (! $file->isValid()) {
            return 'A file could not be uploaded. It may be larger than the server allows. '.($maxBytes === null ? HomeworkLimits::describe()['text'] : 'Use a file of at most '.HomeworkLimits::mb($maxBytes).' MB.');
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (! isset(self::TYPES[$ext]) || ($extensions !== null && ! in_array($ext, $extensions, true))) {
            return 'This type of file is not allowed. Use '.($extensions === null ? HomeworkLimits::describe()['types'] : strtoupper(implode(', ', $extensions))).'.';
        }
        if ($file->getSize() > $limit) {
            return 'A file is larger than '.HomeworkLimits::mb($limit).' MB.';
        }
        $path = (string) $file->getRealPath();
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::TYPES[$ext][0], true)) {
            return "The content of a .{$ext} file does not match its type. Save it again in that format.";
        }
        if (self::TYPES[$ext][2] !== null && ! self::officeIsClean($path, self::TYPES[$ext][2])) {
            return 'A Word, Excel or PowerPoint file is damaged or contains macros. Save it as a plain document.';
        }

        return null;
    }

    public static function mimeFor(string $ext): string
    {
        return self::TYPES[strtolower($ext)][1];
    }

    private static function officeIsClean(string $path, string $folder): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }
        $hasTypes = $zip->locateName('[Content_Types].xml') !== false;
        $hasBody = false;
        $macro = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = strtolower((string) $zip->getNameIndex($i));
            $hasBody = $hasBody || str_starts_with($name, $folder);
            $macro = $macro || str_contains($name, 'vbaproject');
        }
        $types = (string) $zip->getFromName('[Content_Types].xml');
        $zip->close();

        return $hasTypes && $hasBody && ! $macro && ! str_contains(strtolower($types), 'macroenabled');
    }
}
