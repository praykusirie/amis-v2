<?php

namespace App\Modules\Planning\Policies;

use App\Models\User;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Support\PlanningAccess;

/**
 * A draft is seen by its owner only. A submitted plan is seen by anyone who may view the pair (teachers of the pair, the head, a deputy in the band).
 * Only the owner edits, submits or reopens, and only while they may still write that pair.
 */
class LessonPlanPolicy
{
    public function view(User $user, LessonPlan $plan): bool
    {
        if ($plan->owner_id === $user->id) {
            return true;
        }

        return $plan->status === 'submitted' && $this->access($user, $plan)->canView($plan->schoolClass, $plan->subject);
    }

    public function update(User $user, LessonPlan $plan): bool
    {
        return $plan->owner_id === $user->id && $this->access($user, $plan)->canWrite($plan->schoolClass, $plan->subject);
    }

    private function access(User $user, LessonPlan $plan): PlanningAccess
    {
        $plan->loadMissing('schoolClass.yearGroup.section', 'subject');

        return PlanningAccess::for($user, $plan->academic_year_id);
    }
}
