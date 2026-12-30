<?php

namespace App\Modules\Planning\Models;

use App\Modules\Planning\Factories\FrameworkCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One Mathematics framework code a lesson plan may cite. The table stays empty until the owner confirms the list.
 *
 * @property int $id
 * @property string $code
 * @property string $title
 * @property int|null $subject_id
 * @property bool $is_active
 */
class FrameworkCode extends Model
{
    /** @use HasFactory<FrameworkCodeFactory> */
    use HasFactory;

    protected $fillable = ['code', 'title', 'description', 'subject_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function newFactory(): FrameworkCodeFactory
    {
        return FrameworkCodeFactory::new();
    }
}
