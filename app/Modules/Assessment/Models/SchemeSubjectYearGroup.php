<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeSubjectYearGroupFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeSubjectYearGroup extends Model
{
    /** @use HasFactory<SchemeSubjectYearGroupFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'subject_id', 'year_group_id'];

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<YearGroup, $this> */
    public function yearGroup(): BelongsTo
    {
        return $this->belongsTo(YearGroup::class);
    }

    protected static function newFactory(): SchemeSubjectYearGroupFactory
    {
        return SchemeSubjectYearGroupFactory::new();
    }
}
