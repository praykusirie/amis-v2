<?php

namespace App\Modules\Portal\Support;

use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\HomeworkTargets;
use Illuminate\Support\Carbon;

/**
 * The ONLY place the portal reads homework. The caller must already have proved the pupil is the parent's own child (PortalChild::resolve).
 * Who a post reaches comes from HomeworkTargets, the same rule as the staff "visible to N pupils" count. The column lists are explicit: the author,
 * class, withdrawal reason, stored path, hash and MIME type never leave this class.
 */
final class PortalHomework
{
    public const TZ = 'Africa/Dar_es_Salaam';

    /** shortcut: newest 100 by due date, no older-posts paging; add paging when a class passes 100 posts a year. */
    public const LIMIT = 100;

    /** @return list<array{uuid: string, kind: string, title: string, instructions: ?string, subject: string, due_date: ?string, state: string, updated_on: string, files: list<array{uuid: string, name: string, ext: string, size: int}>}> */
    public function forChild(int $studentId): array
    {
        $today = Carbon::now(self::TZ)->toDateString();
        $soon = Carbon::now(self::TZ)->addDays(2)->toDateString();

        return HomeworkTargets::postsForStudent($studentId)
            ->select(['homework_posts.id', 'homework_posts.uuid', 'homework_posts.kind', 'homework_posts.title', 'homework_posts.instructions', 'homework_posts.subject_id', 'homework_posts.due_date', 'homework_posts.updated_at'])
            ->with(['subject:id,name', 'attachments:id,uuid,homework_post_id,display_name,ext,size_bytes,detached_at'])
            ->orderByRaw('homework_posts.due_date is null')->orderBy('homework_posts.due_date')->orderByDesc('homework_posts.id')
            ->limit(self::LIMIT)->get()
            ->map(function (HomeworkPost $p) use ($today, $soon) {
                $due = $p->due_date?->toDateString();

                return [
                    'uuid' => $p->uuid, 'kind' => $p->kind, 'title' => $p->title, 'instructions' => $p->instructions,
                    'subject' => $p->subject->name, 'due_date' => $due,
                    'state' => $due === null ? 'none' : ($due < $today ? 'overdue' : ($due <= $soon ? 'soon' : 'open')),
                    'updated_on' => $p->updated_at->copy()->timezone(self::TZ)->toDateString(),
                    'files' => $p->attachments->map(fn (HomeworkAttachment $a) => ['uuid' => $a->uuid, 'name' => $a->display_name, 'ext' => $a->ext, 'size' => $a->size_bytes])->values()->all(),
                ];
            })->values()->all();
    }

    /** @return array{open: int, next_due: ?string} posts due today or later, and the soonest due date (the overview line) */
    public function summary(int $studentId): array
    {
        $today = Carbon::now(self::TZ)->toDateString();
        $q = HomeworkTargets::postsForStudent($studentId)->where('homework_posts.due_date', '>=', $today);

        return ['open' => (clone $q)->count(), 'next_due' => $q->min('homework_posts.due_date')];
    }

    /** One file of an active post that reaches this pupil, or null. Post uuid and file uuid are resolved together; a detached file is not found. */
    public function file(int $studentId, string $postUuid, string $fileUuid): ?HomeworkAttachment
    {
        $post = HomeworkTargets::postsForStudent($studentId)->where('homework_posts.uuid', $postUuid)->select('homework_posts.id')->first();

        return $post === null ? null : HomeworkAttachment::where('uuid', $fileUuid)->where('homework_post_id', $post->id)->whereNull('detached_at')->first();
    }
}
