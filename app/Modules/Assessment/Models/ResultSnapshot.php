<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\ResultSnapshotFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResultSnapshot extends Model
{
    /** @use HasFactory<ResultSnapshotFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['student_id', 'subject_id', 'level_term_id', 'snapshot_version', 'scheme_version_id', 'result_type', 'payload', 'created_by'];

    protected $casts = ['payload' => 'array'];

    protected static function newFactory(): ResultSnapshotFactory
    {
        return ResultSnapshotFactory::new();
    }
}
