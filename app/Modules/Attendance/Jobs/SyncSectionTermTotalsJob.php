<?php

namespace App\Modules\Attendance\Jobs;

use App\Models\User;
use App\Modules\Attendance\Actions\SyncTermTotalsAction;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Validation\ValidationException;

/** Syncs the term totals of every active class of a section, one class at a time. Each class re-checks the person's right and the term lock, so a class they may not sync, or a closed term, is skipped and counted. */
class SyncSectionTermTotalsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(private readonly int $userId, private readonly int $sectionId, private readonly int $termId) {}

    public function handle(SyncTermTotalsAction $action): void
    {
        $user = User::find($this->userId);
        if ($user === null || ! $user->is_active) {
            return;
        }

        $done = ['classes' => 0, 'skipped_forbidden' => 0, 'skipped_locked' => 0, 'students' => 0, 'created' => 0, 'written' => 0, 'kept' => 0];
        $classes = SchoolClass::where('is_active', true)->whereHas('yearGroup', fn ($q) => $q->where('section_id', $this->sectionId))->orderBy('id')->pluck('id');
        foreach ($classes as $classId) {
            try {
                $result = $action->execute((int) $classId, $this->termId, $user);
                $done['classes']++;
                foreach (['students', 'created', 'written', 'kept'] as $key) {
                    $done[$key] += $result[$key];
                }
            } catch (AuthorizationException) {
                $done['skipped_forbidden']++;
            } catch (ValidationException) {
                $done['skipped_locked']++;
            }
        }

        AuditService::log($user, 'attendance.totals.section_synced', Section::class, $this->sectionId, null, $done + ['term_id' => $this->termId]);
    }
}
