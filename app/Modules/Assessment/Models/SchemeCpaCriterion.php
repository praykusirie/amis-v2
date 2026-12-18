<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeCpaCriterionFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeCpaCriterion extends Model
{
    /** @use HasFactory<SchemeCpaCriterionFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'subject_id', 'name', 'description', 'sort'];

    /** @return BelongsTo<SchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SchemeVersion::class, 'scheme_version_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    protected static function newFactory(): SchemeCpaCriterionFactory
    {
        return SchemeCpaCriterionFactory::new();
    }
}
