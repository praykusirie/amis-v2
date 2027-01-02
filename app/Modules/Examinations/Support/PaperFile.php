<?php

namespace App\Modules\Examinations\Support;

use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Homework\Actions\StoreHomeworkFiles;
use App\Modules\Homework\Support\AttachmentChecker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Puts a checked upload on the private disk under a random name. The caller deletes it if its own transaction fails. */
final class PaperFile
{
    /**
     * @return array{file_path: string, original_filename: string, file_mime: string, file_size: int} the columns of a submission
     *
     * @throws ExamException
     */
    public static function store(UploadedFile $file, int $yearId, string $uuid): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = "exams/{$yearId}/{$uuid}/".Str::uuid().".{$ext}";
        // The disk does not throw, so a failed write must be checked or a paper with no file would be saved.
        if (! Storage::disk('private')->put($path, (string) file_get_contents((string) $file->getRealPath()))) {
            Storage::disk('private')->delete($path); // what a full disk left behind
            throw new ExamException('The file could not be saved. Try again.', 'file');
        }

        return [
            'file_path' => $path, 'original_filename' => StoreHomeworkFiles::displayName($file->getClientOriginalName(), $ext),
            'file_mime' => AttachmentChecker::mimeFor($ext), 'file_size' => (int) $file->getSize(),
        ];
    }
}
