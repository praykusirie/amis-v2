<?php

namespace App\Modules\Homework\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Homework\Exceptions\HomeworkException;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Parents lose the post at once. The row and the files stay (no hard delete). The audit holds the length of the reason, never the text. */
class WithdrawHomeworkAction
{
    public const MIN_REASON = 10;

    /** @throws HomeworkException */
    public function execute(User $actor, HomeworkPost $post, string $reason): HomeworkPost
    {
        $post->loadMissing('schoolClass.yearGroup.section', 'subject');
        Gate::forUser($actor)->authorize('withdraw', $post);
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON) {
            throw new HomeworkException('Give a reason of at least '.self::MIN_REASON.' characters.');
        }

        return DB::transaction(function () use ($actor, $post, $reason): HomeworkPost {
            $locked = HomeworkPost::whereKey($post->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                throw new HomeworkException('This post is already withdrawn.');
            }
            $locked->forceFill(['status' => 'withdrawn', 'withdrawn_by' => $actor->id, 'withdrawn_at' => now(), 'withdraw_reason' => $reason, 'version' => $locked->version + 1])->save();
            AuditService::log($actor, 'homework.withdrawn', 'homework_post', $locked->id, null, ['reason_length' => mb_strlen($reason)]);

            return $locked;
        });
    }
}
