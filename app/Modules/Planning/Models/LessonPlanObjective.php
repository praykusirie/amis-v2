<?php

namespace App\Modules\Planning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $lesson_plan_id
 * @property string $kind objective or success_criteria
 * @property int $sort
 * @property string $text
 */
class LessonPlanObjective extends Model
{
    public $timestamps = false;

    public const KINDS = ['objective', 'success_criteria'];

    protected $fillable = ['lesson_plan_id', 'kind', 'sort', 'text'];
}
