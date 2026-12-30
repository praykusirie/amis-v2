<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Factories\GuardianFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null $children_count Set by withCount(['students as children' => ...]) on the portal access list.
 * @property bool|null $invited Set by withExists(['invites as invited' => ...]) on the portal access list.
 */
class Guardian extends Model
{
    /** @use HasFactory<GuardianFactory> */
    use HasFactory;

    protected $fillable = [
        'full_name',
        'phone',
        'phone_e164',
        'whatsapp',
        'email',
        'preferred_channel',
        'receive_reports',
        'is_primary',
        'address',
        'occupation',
        'notes',
        'user_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'receive_reports' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Student, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_student')
            ->withPivot(['relation', 'is_primary', 'receive_reports']);
    }

    /** @return BelongsTo<User, $this> */
    public function portalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<PortalInvite, $this> */
    public function invites(): HasMany
    {
        return $this->hasMany(PortalInvite::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function newFactory(): GuardianFactory
    {
        return GuardianFactory::new();
    }
}
