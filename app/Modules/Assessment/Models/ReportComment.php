<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\ReportCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The whole-report comment of one student for one term. Written only through the comment Actions. */
class ReportComment extends Model
{
    /** @use HasFactory<ReportCommentFactory> */
    use HasFactory;

    protected $fillable = [
        'student_id', 'level_term_id', 'class_teacher_notes', 'auto_comment', 'comment_rule_id', 'strengths',
        'areas_for_improvement', 'framework_codes', 'lesson_objective_ref', 'version', 'entered_by',
    ];

    protected $casts = ['framework_codes' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected static function newFactory(): ReportCommentFactory
    {
        return ReportCommentFactory::new();
    }
}
