<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Factories\UserPermissionRevokeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Permission;

class UserPermissionRevoke extends Model
{
    /** @use HasFactory<UserPermissionRevokeFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'permission_id',
        'revoked_by',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Permission, $this> */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    /** @return BelongsTo<User, $this> */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    protected static function newFactory(): UserPermissionRevokeFactory
    {
        return UserPermissionRevokeFactory::new();
    }
}
