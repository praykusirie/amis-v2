<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Factories\RoleSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/**
 * Manager-ladder settings of one role: its level (rank), whether heads and deputies may hand it out, and whether it is built in.
 * The rank is never taken from a request; it comes from the level an admin picks, mapped on the server.
 */
class RoleSetting extends Model
{
    /** @use HasFactory<RoleSettingFactory> */
    use HasFactory;

    protected $fillable = [
        'role_id',
        'label',
        'label_key',
        'description',
        'rank',
        'is_system',
        'managers_may_assign',
        'created_by_user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'is_system' => 'boolean',
            'managers_may_assign' => 'boolean',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    protected static function newFactory(): RoleSettingFactory
    {
        return RoleSettingFactory::new();
    }
}
