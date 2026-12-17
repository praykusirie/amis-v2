<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeComponentFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SchemeComponent extends Model
{
    /** @use HasFactory<SchemeComponentFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'key', 'label', 'group_key', 'weight', 'sort', 'opens_window'];

    protected $casts = ['weight' => 'decimal:2'];

    protected static function newFactory(): SchemeComponentFactory
    {
        return SchemeComponentFactory::new();
    }
}
