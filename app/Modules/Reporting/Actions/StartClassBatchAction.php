<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Jobs\GenerateClassReportCardsJob;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Starts one class run. Two clicks on Generate give ONE batch: the class row is locked inside the transaction and a queued or running batch
 * for the same class and term is returned instead of a second one. The roster is the class's enrolled pupils; withdrawn ones are left out.
 */
class StartClassBatchAction
{
    /** @throws CardException */
    public function execute(User $actor, SchoolClass $class, LevelTerm $levelTerm, string $scope = 'class'): ReportCardBatch
    {
        Gate::forUser($actor)->authorize('generateClass', [ReportCard::class, $class, $levelTerm]);
        $class->loadMissing('yearGroup');
        $levelTerm->loadMissing('term');
        $sectionId = (int) $class->yearGroup->section_id;

        [$batch, $fresh] = DB::transaction(function () use ($actor, $class, $levelTerm, $sectionId, $scope): array {
            SchoolClass::whereKey($class->id)->lockForUpdate()->firstOrFail();
            if (! ReportCardTerm::isOpen($levelTerm->id, $sectionId)) {
                throw new CardException('term_not_open');
            }
            $active = ReportCardBatch::where('class_id', $class->id)->where('level_term_id', $levelTerm->id)->whereIn('status', ['queued', 'running'])->orderByDesc('id')->first();
            if ($active !== null) {
                return [$active, false];
            }

            $ids = collect(MarkRoster::classStudentIds($class, (int) $levelTerm->term->academic_year_id))->sort()->values();
            $batch = ReportCardBatch::create([
                'uuid' => (string) Str::uuid(), 'class_id' => $class->id, 'section_id' => $sectionId, 'level_term_id' => $levelTerm->id, 'scope' => $scope,
                'requested_by' => $actor->id, 'status' => 'queued', 'total' => $ids->count(),
            ]);
            $now = now();
            $batch->items()->insert($ids->map(fn ($id) => ['batch_id' => $batch->id, 'student_id' => $id, 'created_at' => $now, 'updated_at' => $now])->all());
            AuditService::log($actor, 'report_card.batch_queued', ReportCardBatch::class, $batch->id, null, [
                'class_id' => $class->id, 'level_term_id' => $levelTerm->id, 'total' => $batch->total, 'scope' => $scope,
            ]);

            return [$batch, true];
        });

        // A queued batch whose job was lost (nobody moved it for 10 minutes) is started again by the next click.
        if ($fresh || $batch->isStale()) {
            $batch->touch();
            GenerateClassReportCardsJob::dispatch($batch->id);
        }

        return $batch;
    }
}
