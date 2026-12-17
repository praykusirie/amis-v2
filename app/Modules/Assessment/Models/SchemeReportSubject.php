<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeReportSubjectFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeReportSubject extends Model
{
    /** @use HasFactory<SchemeReportSubjectFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'subject_id', 'sort'];

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    protected static function newFactory(): SchemeReportSubjectFactory
    {
        return SchemeReportSubjectFactory::new();
    }
}
