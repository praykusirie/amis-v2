<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\LessonPlanException;
use App\Modules\Planning\Models\FrameworkCode;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Models\LessonPlanObjective;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Saves a draft. Compare-and-swap on `version`. Objectives and codes are replaced as a whole. Audit holds field names, never text. */
class SaveLessonPlanAction
{
    public const FIELDS = ['topic', 'timing_minutes', ...LessonPlan::TEXT_FIELDS];

    /**
     * @param  array<string, mixed>  $data  topic, timing_minutes, the text fields, objectives (list of kind/text), framework_code_ids
     *
     * @throws LessonPlanException
     */
    public function execute(LessonPlan $plan, array $data, int $version, User $actor): LessonPlan
    {
        $plan->loadMissing(['schoolClass.yearGroup.section', 'subject']);
        Gate::forUser($actor)->authorize('update', $plan);

        return DB::transaction(function () use ($plan, $data, $version, $actor): LessonPlan {
            $locked = LessonPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw new LessonPlanException('A submitted lesson plan is read-only. Reopen it to edit.');
            }
            if ($locked->version !== $version) {
                throw new LessonPlanException('This lesson plan changed in another window. Reload the page to see it, then edit again.');
            }

            $changed = [];
            foreach (array_intersect_key($data, array_flip(self::FIELDS)) as $field => $value) {
                $value = is_string($value) ? (trim($value) === '' ? null : $value) : $value;
                if ($locked->{$field} !== $value) {
                    $locked->{$field} = $value;
                    $changed[] = $field;
                }
            }

            if (array_key_exists('objectives', $data)) {
                LessonPlanObjective::where('lesson_plan_id', $locked->id)->delete();
                $sort = ['objective' => 0, 'success_criteria' => 0];
                foreach ((array) $data['objectives'] as $item) {
                    $text = trim((string) ($item['text'] ?? ''));
                    if ($text !== '' && in_array($item['kind'] ?? null, LessonPlanObjective::KINDS, true)) {
                        LessonPlanObjective::create(['lesson_plan_id' => $locked->id, 'kind' => $item['kind'], 'sort' => $sort[$item['kind']]++, 'text' => $text]);
                    }
                }
                $changed[] = 'objectives';
            }

            if (array_key_exists('framework_code_ids', $data)) {
                // Only active codes of this plan's own subject: the picker shows nothing elsewhere, and a forged id cannot get through.
                $ids = FrameworkCode::whereIn('id', (array) $data['framework_code_ids'])->where('is_active', true)->where('subject_id', $locked->subject_id)->pluck('id')->all();
                $locked->frameworkCodes()->sync($ids);
                $changed[] = 'framework_codes';
            }

            $locked->forceFill(['updated_by' => $actor->id, 'version' => $locked->version + 1])->save();
            AuditService::log($actor, 'lesson_plan.saved', 'lesson_plan', $locked->id, null, ['fields' => $changed]);

            return $locked;
        });
    }
}
