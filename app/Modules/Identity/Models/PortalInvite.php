<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Factories\PortalInviteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation to open a portal account. Holds the keyed hash of the secret, never the secret.
 *
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 * @property string $channel
 * @property int $attempts
 */
class PortalInvite extends Model
{
    /** @use HasFactory<PortalInviteFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const CHANNELS = ['email', 'code'];

    protected $fillable = [
        'uuid', 'guardian_id', 'channel', 'email_snapshot', 'phone_snapshot', 'token_hash',
        'expires_at', 'attempts', 'used_at', 'revoked_at', 'revoked_reason', 'created_by',
    ];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Keyed hash, so a copy of the table alone cannot be used to guess a short code offline. */
    public static function hashSecret(string $secret): string
    {
        return hash_hmac('sha256', $secret, (string) config('app.key'));
    }

    /**
     * Not used, not revoked, not expired.
     *
     * @param  Builder<PortalInvite>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** @return BelongsTo<Guardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function newFactory(): PortalInviteFactory
    {
        return PortalInviteFactory::new();
    }
}
