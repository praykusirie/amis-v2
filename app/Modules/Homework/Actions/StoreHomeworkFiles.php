<?php

namespace App\Modules\Homework\Actions;

use App\Modules\Homework\Exceptions\HomeworkException;
use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\AttachmentChecker;
use App\Modules\Homework\Support\HomeworkLimits;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Checks and stores the files of one post. The checks run here too, not only in the Form Request. The caller deletes the returned paths if its own
 * transaction fails. The stored name is random; the original name is kept only as a cleaned display name.
 */
class StoreHomeworkFiles
{
    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $stored  paths written so far (filled in so the caller can clean up)
     * @return list<HomeworkAttachment>
     *
     * @throws HomeworkException
     */
    public function execute(HomeworkPost $post, array $files, array &$stored): array
    {
        $existing = $post->attachments()->get();
        if ($existing->count() + count($files) > HomeworkLimits::MAX_FILES) {
            throw new HomeworkException('A post can have at most '.HomeworkLimits::MAX_FILES.' files.');
        }
        $total = (int) $existing->sum('size_bytes') + array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $files));
        if ($total > HomeworkLimits::perPost()) {
            throw new HomeworkException('The files together are larger than '.HomeworkLimits::mb(HomeworkLimits::perPost()).' MB.');
        }
        foreach ($files as $file) {
            if (($problem = AttachmentChecker::problem($file)) !== null) {
                throw new HomeworkException($problem);
            }
        }

        $made = [];
        foreach ($files as $file) {
            $ext = strtolower($file->getClientOriginalExtension());
            $uuid = (string) Str::uuid();
            $path = "homework/{$post->academic_year_id}/{$post->uuid}/{$uuid}.{$ext}";
            Storage::disk('private')->put($path, (string) file_get_contents((string) $file->getRealPath()));
            $stored[] = $path;
            $made[] = HomeworkAttachment::create([
                'uuid' => $uuid, 'homework_post_id' => $post->id, 'stored_path' => $path, 'display_name' => self::displayName($file->getClientOriginalName(), $ext),
                'ext' => $ext, 'mime' => AttachmentChecker::mimeFor($ext), 'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', (string) $file->getRealPath()),
            ]);
        }

        return $made;
    }

    /** For display only: no path parts, no control characters, no leading dots, at most 100 characters, always ending in the real extension. */
    public static function displayName(string $original, string $ext): string
    {
        $base = pathinfo(str_replace('\\', '/', $original), PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $base), " .\t");
        $base = Str::limit($base === '' ? 'file' : $base, 100, '');

        return "{$base}.{$ext}";
    }
}
