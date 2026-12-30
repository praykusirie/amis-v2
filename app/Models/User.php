<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property-read bool|null $has_photo Set by scopeWithHasPhoto(); true when the staff profile holds a photo.
 * @property Carbon|null $last_login_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Section, $this> */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'user_sections');
    }

    /**
     * Sections this user works in for scoping students, classes and teaching. A deputy with any assigned section
     * reaches all three secondary sections; holding deputy.all_classes widens a deputy to every section.
     *
     * @return Builder<Section>|BelongsToMany<Section, $this>
     */
    public function scopedSections(): Builder|BelongsToMany
    {
        if ($this->hasRole(['deputy_lower_secondary', 'deputy_upper_secondary'])) {
            if ($this->can('deputy.all_classes')) {
                return Section::query();
            }
            if ($this->sections()->exists()) {
                return Section::whereIn('code', ['lower_secondary', 'igcse', 'a_level']);
            }
        }

        return $this->sections();
    }

    /** A parent-only account: its one role is `parent`. It sees the portal and nothing else (EnsurePortalOnlyUser). */
    public function isPortalOnly(): bool
    {
        $roles = $this->getRoleNames();

        return $roles->count() === 1 && $roles->first() === 'parent';
    }

    /** @return HasMany<UserPermissionRevoke, $this> */
    public function permissionRevokes(): HasMany
    {
        return $this->hasMany(UserPermissionRevoke::class);
    }

    /**
     * Adds a plain `has_photo` boolean (never the file path) for the avatar next to a staff name.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithHasPhoto(Builder $query): void
    {
        $query->withExists(['staffProfile as has_photo' => fn (Builder $q) => $q->whereNotNull('photo_path')->where('photo_path', '!=', '')]);
    }

    /** @return HasOne<StaffProfile, $this> */
    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }
}
