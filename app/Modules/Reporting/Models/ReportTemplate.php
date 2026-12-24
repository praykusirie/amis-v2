<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Reporting\Factories\ReportTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One printed card layout. `config` holds the layout facts (prints_attendance, subject order, header fields, which year groups it serves).
 *
 * @property string $key
 * @property string $name
 * @property string $view
 * @property array<string, mixed> $config
 * @property int $version
 */
class ReportTemplate extends Model
{
    /** @use HasFactory<ReportTemplateFactory> */
    use HasFactory;

    /** The five layouts. Lower Secondary, IGCSE and A-Level share `secondary`. */
    public const KEYS = ['ey_skill3', 'ey_skill4', 'primary_y1_2', 'primary_y3_6', 'secondary'];

    protected $fillable = ['key', 'name', 'view', 'config', 'version', 'is_active'];

    protected function casts(): array
    {
        return ['config' => 'array', 'version' => 'integer', 'is_active' => 'boolean'];
    }

    public function printsAttendance(): bool
    {
        return (bool) ($this->config['prints_attendance'] ?? false);
    }

    protected static function newFactory(): ReportTemplateFactory
    {
        return ReportTemplateFactory::new();
    }
}
