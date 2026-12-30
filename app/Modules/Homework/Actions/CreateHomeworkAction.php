<?php

namespace App\Modules\Homework\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use App\Modules\Homework\Exceptions\HomeworkException;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\HomeworkTerm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class CreateHomeworkAction
{
    public function __construct(private readonly StoreHomeworkFiles $files) {}

    /**
     * @param  array{class_id: int, subject_id: int, kind: string, title: string, instructions?: ?string, due_date?: ?string}  $data
     * @param  list<UploadedFile>  $uploads
     *
     * @throws HomeworkException
     */
    public function execute(User $actor, array $data, array $uploads): HomeworkPost
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail($data['class_id']);
        $subject = Subject::findOrFail($data['subject_id']);
        $term = HomeworkTerm::for($class);
        Gate::forUser($actor)->authorize('post', [HomeworkPost::class, $class, $subject, $term->academic_year_id]);
        if ($subject->section_id !== $class->yearGroup->section_id || ! $subject->is_active) {
            throw new HomeworkException('That subject is not taught in this class.');
        }
        if ($data['kind'] === 'homework' && empty($data['due_date'])) {
            throw new HomeworkException('Homework needs a due date. A worksheet does not.');
        }

        $stored = [];
        try {
            return DB::transaction(function () use ($actor, $data, $uploads, $class, $subject, $term, &$stored): HomeworkPost {
                $post = HomeworkPost::create([
                    'uuid' => (string) Str::uuid(), 'academic_year_id' => $term->academic_year_id, 'term_id' => $term->id, 'class_id' => $class->id,
                    'subject_id' => $subject->id, 'posted_by' => $actor->id, 'kind' => $data['kind'], 'title' => trim($data['title']),
                    'instructions' => self::blankToNull($data['instructions'] ?? null), 'due_date' => $data['due_date'] ?? null, 'status' => 'active', 'version' => 1,
                ]);
                $made = $this->files->execute($post, $uploads, $stored);
                AuditService::log($actor, 'homework.posted', 'homework_post', $post->id, null, [
                    'class_id' => $class->id, 'subject_id' => $subject->id, 'kind' => $post->kind, 'attachments' => count($made),
                ]);

                return $post;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }
    }

    public static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
