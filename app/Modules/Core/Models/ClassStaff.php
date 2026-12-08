<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\ClassStaffFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassStaff extends Model
{
    /** @use HasFactory<ClassStaffFactory> */
    use HasFactory;

    protected $table = 'class_staff';

    protected $fillable = [
        'class_id',
        'user_id',
        'role',
    ];

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): ClassStaffFactory
    {
        return ClassStaffFactory::new();
    }
}
