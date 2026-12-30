<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Attendance\Factories\SchoolClosureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
class SchoolClosure extends Model
{
    /** @use HasFactory<SchoolClosureFactory> */
    use HasFactory;

    protected $fillable = [
        'start_date',
        'end_date',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    protected static function newFactory(): SchoolClosureFactory
    {
        return SchoolClosureFactory::new();
    }
}
