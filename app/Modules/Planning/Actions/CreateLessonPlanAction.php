<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\LessonPlanException;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Models\LessonPlanObjective;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Starts a draft lesson plan under a teaching scheme row, pre-filled with the row's topic and objective. Several lessons per week or day (lesson_no). */
class CreateLessonPlanAction
{
    public const MAX_PER_SLOT = 20;

    /** @throws LessonPlanException */
    public function execute(SchemeRow $row, User $actor): LessonPlan
    {
        $row->loadMissing(['schoolClass.yearGroup.section', 'subject', 'term']);
        Gate::forUser($actor)->authorize('update', $row);
        if ($row->row_type !== 'teaching') {
            throw new LessonPlanException('Lesson plans go under teaching weeks only.');
        }

        return DB::transaction(function () use ($row, $actor): LessonPlan {
            SchemeRow::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $slot = ['term_id' => $row->term_id, 'class_id' => $row->class_id, 'subject_id' => $row->subject_id, 'week_no' => $row->week_no, 'day_no' => $row->day_no];
            $last = (int) LessonPlan::where($slot)->max('lesson_no');
            if ($last >= self::MAX_PER_SLOT) {
                throw new LessonPlanException('This week already has the most lesson plans allowed.');
            }
            $plan = LessonPlan::create($slot + [
                'academic_year_id' => $row->academic_year_id, 'scheme_row_id' => $row->id, 'lesson_no' => $last + 1,
                'topic' => $row->topic, 'status' => 'draft', 'owner_id' => $actor->id, 'updated_by' => $actor->id, 'version' => 1,
            ]);
            if ($row->objective !== null && $row->objective !== '') {
                LessonPlanObjective::create(['lesson_plan_id' => $plan->id, 'kind' => 'objective', 'sort' => 0, 'text' => mb_substr($row->objective, 0, 1000)]);
            }
            AuditService::log($actor, 'lesson_plan.created', 'lesson_plan', $plan->id, null, ['scheme_row_id' => $row->id, 'lesson_no' => $plan->lesson_no]);

            return $plan;
        });
    }
}
