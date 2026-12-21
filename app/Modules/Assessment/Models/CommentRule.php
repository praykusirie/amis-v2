<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\CommentRuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommentRule extends Model
{
    /** @use HasFactory<CommentRuleFactory> */
    use HasFactory;

    protected $fillable = ['grade_scale_id', 'grade_label', 'template_text', 'is_active', 'created_by', 'updated_by'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return BelongsTo<GradeScale, $this> */
    public function gradeScale(): BelongsTo
    {
        return $this->belongsTo(GradeScale::class);
    }

    public function sectionId(): int
    {
        return $this->gradeScale->sectionId();
    }

    protected static function newFactory(): CommentRuleFactory
    {
        return CommentRuleFactory::new();
    }
}
