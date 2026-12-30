<?php

namespace App\Modules\Homework\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Homework\Exceptions\HomeworkException;
use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** The author edits any time. Detaching a file keeps it on disk (evidence); parents always see the current version. */
class UpdateHomeworkAction
{
    private const FIELDS = ['kind', 'title', 'instructions', 'due_date'];

    public function __construct(private readonly StoreHomeworkFiles $files) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $uploads
     * @param  list<string>  $detach  attachment uuids
     *
     * @throws HomeworkException
     */
    public function execute(User $actor, HomeworkPost $post, array $data, int $version, array $uploads, array $detach): HomeworkPost
    {
        $post->loadMissing('schoolClass.yearGroup.section', 'subject');
        Gate::forUser($actor)->authorize('update', $post);

        $stored = [];
        try {
            return DB::transaction(function () use ($actor, $post, $data, $version, $uploads, $detach, &$stored): HomeworkPost {
                $locked = HomeworkPost::whereKey($post->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'active') {
                    throw new HomeworkException('A withdrawn post cannot be edited.');
                }
                if ($locked->version !== $version) {
                    throw new HomeworkException('Someone else changed this post. Reload the page to see their changes, then edit again.');
                }
                $kind = $data['kind'] ?? $locked->kind;
                $due = array_key_exists('due_date', $data) ? $data['due_date'] : $locked->due_date?->toDateString();
                if ($kind === 'homework' && empty($due)) {
                    throw new HomeworkException('Homework needs a due date. A worksheet does not.');
                }

                $changed = [];
                foreach (array_intersect_key($data, array_flip(self::FIELDS)) as $field => $value) {
                    $value = is_string($value) ? ($field === 'title' ? trim($value) : CreateHomeworkAction::blankToNull($value)) : $value;
                    $old = $locked->{$field};
                    $same = $old instanceof \DateTimeInterface ? ($value !== null && $old->format('Y-m-d') === (string) $value) : $old === $value;
                    if (! $same) {
                        $locked->{$field} = $value;
                        $changed[] = $field;
                    }
                }

                $detached = HomeworkAttachment::where('homework_post_id', $locked->id)->whereNull('detached_at')->whereIn('uuid', $detach)->update(['detached_at' => now()]);
                $made = $this->files->execute($locked, $uploads, $stored);

                if ($changed !== [] || $detached > 0 || $made !== []) {
                    $locked->version++;
                    $locked->save();
                    $locked->touch();
                    AuditService::log($actor, 'homework.updated', 'homework_post', $locked->id, null, ['fields' => $changed, 'added' => count($made), 'detached' => $detached]);
                }

                return $locked;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }
    }
}
