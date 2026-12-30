<?php

namespace App\Modules\Homework\Factories;

use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<HomeworkAttachment> */
class HomeworkAttachmentFactory extends Factory
{
    protected $model = HomeworkAttachment::class;

    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'homework_post_id' => HomeworkPost::factory(),
            'stored_path' => "homework/test/{$uuid}.pdf",
            'display_name' => 'sheet.pdf',
            'ext' => 'pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 100,
            'sha256' => hash('sha256', $uuid),
        ];
    }
}
