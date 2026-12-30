<?php

namespace Tests\Feature\Homework;

use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The private disk is NOT faked here: the file really lands under storage/app/private, outside the web root, and is cleaned up afterwards. */
class HomeworkRealDiskTest extends TestCase
{
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    public function test_the_file_is_written_to_the_real_private_disk_and_is_not_web_reachable(): void
    {
        $this->worldSetUp();
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        $teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($teacher, $class, $physics);

        try {
            $this->actingAs($teacher)->post(route('homework.store'), ['class_id' => $class->id, 'subject_id' => $physics->id, 'kind' => 'worksheet', 'title' => 'T', 'files' => [$this->pdf()]])->assertSessionHasNoErrors();
            $att = HomeworkAttachment::firstOrFail();

            $this->assertFileExists(storage_path('app/private/'.$att->stored_path));
            $this->assertStringStartsNotWith(public_path(), storage_path('app/private/'.$att->stored_path));
            $this->assertGreaterThanOrEqual(400, $this->get('/storage/'.$att->stored_path)->getStatusCode());
        } finally {
            $post = HomeworkPost::first();
            if ($post) {
                Storage::disk('private')->deleteDirectory("homework/{$post->academic_year_id}/{$post->uuid}");
            }
        }
    }
}
