<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Factories\StaffProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffProfile extends Model
{
    /** @use HasFactory<StaffProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'staff_number',
        'phone',
        'job_title',
        'department',
        'employment_type',
        'date_joined',
        'emergency_contact_name',
        'emergency_contact_phone',
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'date_joined' => 'date',
        ];
    }

    protected static function newFactory(): StaffProfileFactory
    {
        return StaffProfileFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
