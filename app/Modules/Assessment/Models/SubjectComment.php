<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\SubjectCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One subject's comment on one student for one term (secondary). Written only through the comment Actions. */
class SubjectComment extends Model
{
    /** @use HasFactory<SubjectCommentFactory> */
    use HasFactory;

    protected $fillable = [
        'student_id', 'subject_id', 'level_term_id', 'strengths', 'areas_for_improvement', 'auto_comment', 'comment_rule_id',
        'framework_codes', 'lesson_objective_ref', 'version', 'entered_by',
    ];

    protected $casts = ['framework_codes' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected static function newFactory(): SubjectCommentFactory
    {
        return SubjectCommentFactory::new();
    }
}
