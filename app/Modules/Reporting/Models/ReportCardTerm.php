<?php

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Factories\ReportCardTermFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether cards may be made for one section in one level term. No row, or mode "closed", means no card. The reason is hidden from array
 * and JSON output: only the term screen shows it, and only to admins.
 *
 * @property string $mode
 * @property string|null $reason
 */
class ReportCardTerm extends Model
{
    /** @use HasFactory<ReportCardTermFactory> */
    use HasFactory;

    protected $fillable = ['level_term_id', 'section_id', 'mode', 'opened_by', 'reason'];

    protected $hidden = ['reason'];

    public static function isOpen(int $levelTermId, int $sectionId): bool
    {
        return self::where('level_term_id', $levelTermId)->where('section_id', $sectionId)->where('mode', 'open')->exists();
    }

    /** @return BelongsTo<LevelTerm, $this> */
    public function levelTerm(): BelongsTo
    {
        return $this->belongsTo(LevelTerm::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    protected static function newFactory(): ReportCardTermFactory
    {
        return ReportCardTermFactory::new();
    }
}
