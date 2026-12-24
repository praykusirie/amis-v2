<?php

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Reporting\Factories\ReportAssetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An image printed on report cards (logo, stamp, a signature). One row per slot; the file is on the private disk.
 *
 * @property string $kind
 * @property string $slot
 * @property int|null $owner_user_id
 * @property string $path
 * @property string $mime
 * @property string $sha256
 */
class ReportAsset extends Model
{
    /** @use HasFactory<ReportAssetFactory> */
    use HasFactory;

    public const DISK = 'private';

    /** Kinds filled once for the school; they need reports.templates.manage. */
    public const BRANDING_KINDS = ['logo', 'report_logo', 'stamp', 'primary_head_signature', 'secondary_head_signature'];

    /** A teacher's own signature: one slot per user. */
    public const SIGNATURE = 'signature';

    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    protected $fillable = ['kind', 'slot', 'owner_user_id', 'path', 'mime', 'size', 'width', 'height', 'sha256', 'uploaded_by'];

    public static function slotFor(string $kind, ?int $ownerId): string
    {
        return $kind === self::SIGNATURE ? self::SIGNATURE.':'.$ownerId : $kind;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    protected static function newFactory(): ReportAssetFactory
    {
        return ReportAssetFactory::new();
    }
}
