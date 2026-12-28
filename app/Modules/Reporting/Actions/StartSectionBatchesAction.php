<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use Illuminate\Support\Facades\Gate;

/** Queues every class of a section: heads, deputies in band, admin and super_admin only. Each class is its own batch with its own zip. */
class StartSectionBatchesAction
{
    public function __construct(private StartClassBatchAction $start) {}

    /** @return list<ReportCardBatch> */
    public function execute(User $actor, Section $section, LevelTerm $levelTerm): array
    {
        Gate::forUser($actor)->authorize('generateSection', [ReportCard::class, $section, $levelTerm]);

        $batches = [];
        foreach (SchoolClass::whereIn('year_group_id', $section->yearGroups()->select('id'))->where('is_active', true)->orderBy('id')->get() as $class) {
            $batches[] = $this->start->execute($actor, $class, $levelTerm, 'section');
        }

        return $batches;
    }
}
