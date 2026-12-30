<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\LessonPlanException;
use App\Modules\Planning\Models\LessonPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Submit (draft to submitted, read-only for others) or reopen (submitted back to draft). The owner only; no approval step. */
class SubmitLessonPlanAction
{
    /** @throws LessonPlanException */
    public function execute(string $to, LessonPlan $plan, User $actor): LessonPlan
    {
        $plan->loadMissing(['schoolClass.yearGroup.section', 'subject']);
        Gate::forUser($actor)->authorize('update', $plan);
        $from = $to === 'submitted' ? 'draft' : 'submitted';

        return DB::transaction(function () use ($to, $from, $plan, $actor): LessonPlan {
            $locked = LessonPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== $from) {
                throw new LessonPlanException($to === 'submitted' ? 'This lesson plan is already submitted.' : 'Only a submitted lesson plan can be reopened.');
            }
            if ($to === 'submitted' && ($locked->topic === null || $locked->topic === '')) {
                throw new LessonPlanException('Add a topic before submitting.');
            }
            $locked->forceFill(['status' => $to, 'submitted_at' => $to === 'submitted' ? now() : null, 'updated_by' => $actor->id, 'version' => $locked->version + 1])->save();
            AuditService::log($actor, $to === 'submitted' ? 'lesson_plan.submitted' : 'lesson_plan.reopened', 'lesson_plan', $locked->id, ['status' => $from], ['status' => $to]);

            return $locked;
        });
    }
}
