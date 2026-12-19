<?php

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Reporting\Factories\ReportExportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed> $spec
 * @property Carbon $expires_at
 */
class ReportExport extends Model
{
    /** @use HasFactory<ReportExportFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid', 'user_id', 'report_key', 'format', 'status', 'spec', 'row_count', 'file_path', 'file_size',
        'failure_code', 'expires_at', 'started_at', 'finished_at', 'last_downloaded_at', 'download_count',
    ];

    protected function casts(): array
    {
        return [
            'spec' => 'array',
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDownloadable(): bool
    {
        return $this->status === 'ready' && $this->file_path !== null && $this->expires_at->isFuture();
    }

    protected static function newFactory(): ReportExportFactory
    {
        return ReportExportFactory::new();
    }
}
