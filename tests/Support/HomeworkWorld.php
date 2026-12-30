<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** Real file bytes for the upload tests (the server checks content, not the name) and small builders for posts. Use with MarksWorld. */
trait HomeworkWorld
{
    protected function pdf(string $name = 'sheet.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }

    protected function png(string $name = 'pic.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    }

    protected function jpg(string $name = 'pic.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");
    }

    /** @param  list<string>  $extra  extra zip entries, e.g. ['xl/vbaProject.bin'] */
    protected function office(string $name, string $folder, array $extra = []): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'hw');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip->addFromString("{$folder}document.xml", '<x/>');
        foreach ($extra as $entry) {
            $zip->addFromString($entry, 'x');
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function postFor(SchoolClass $class, Subject $subject, User $author, array $over = []): HomeworkPost
    {
        return HomeworkPost::factory()->create($over + [
            'academic_year_id' => $this->year->id, 'term_id' => $this->term->term_id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'posted_by' => $author->id,
        ]);
    }

    protected function attach(HomeworkPost $post, string $content = "%PDF-1.4\n%%EOF\n", string $mime = 'application/pdf', string $ext = 'pdf'): HomeworkAttachment
    {
        $att = HomeworkAttachment::factory()->create(['homework_post_id' => $post->id, 'ext' => $ext, 'mime' => $mime, 'display_name' => "work.{$ext}", 'size_bytes' => strlen($content)]);
        $att->update(['stored_path' => "homework/{$post->academic_year_id}/{$post->uuid}/{$att->uuid}.{$ext}"]);
        Storage::disk('private')->put($att->stored_path, $content);

        return $att;
    }
}
