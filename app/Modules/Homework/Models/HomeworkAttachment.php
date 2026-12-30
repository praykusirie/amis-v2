<?php

namespace App\Modules\Homework\Models;

use App\Modules\Homework\Factories\HomeworkAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A file on a post. The stored name is random and lives on the private disk; the display name is for people only.
 *
 * @property int $id
 * @property string $uuid
 * @property int $homework_post_id
 * @property string $stored_path
 * @property string $display_name
 * @property string $ext
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 * @property Carbon|null $detached_at
 */
class HomeworkAttachment extends Model
{
    /** @use HasFactory<HomeworkAttachmentFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['uuid', 'homework_post_id', 'stored_path', 'display_name', 'ext', 'mime', 'size_bytes', 'sha256', 'detached_at'];

    protected function casts(): array
    {
        return ['detached_at' => 'datetime', 'size_bytes' => 'integer'];
    }

    protected static function newFactory(): HomeworkAttachmentFactory
    {
        return HomeworkAttachmentFactory::new();
    }

    /** @return BelongsTo<HomeworkPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(HomeworkPost::class, 'homework_post_id');
    }
}
