<?php

namespace App\Modules\Imports\Jobs;

use App\Models\User;
use App\Modules\Core\Actions\AssignTeacherAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Models\Import;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class CommitTeachingLoadImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly int $importId,
        private readonly int $actorId,
    ) {}

    public function handle(): void
    {
        $import = Import::findOrFail($this->importId);
        $actor = User::findOrFail($this->actorId);

        Gate::forUser($actor)->authorize('create', [Import::class, 'teaching_load']);

        $import->update(['status' => 'committing']);

        $totals = ['created' => 0, 'skipped' => 0, 'failed' => 0];

        $rows = $import->rows()->whereIn('status', ['new', 'committed', 'duplicate'])->get();

        foreach ($rows as $row) {
            if (in_array($row->status, ['committed', 'duplicate'], true)) {
                $totals['skipped']++;

                continue;
            }

            try {
                DB::transaction(function () use ($row, $actor, &$totals) {
                    $payload = $row->payload ?? [];

                    $teacher = User::findOrFail($payload['teacher_id']);
                    $class = SchoolClass::findOrFail($payload['class_id']);
                    $subject = Subject::findOrFail($payload['subject_id']);
                    $year = AcademicYear::findOrFail($payload['academic_year_id']);

                    $assignmentResult = 'created';
                    try {
                        (new AssignTeacherAction)->execute($actor, $teacher, $class, $subject, $year);
                        $totals['created']++;
                    } catch (\InvalidArgumentException $e) {
                        // "already exists" is idempotent — treat as skipped
                        if (str_contains($e->getMessage(), 'already exists')) {
                            $totals['skipped']++;
                            $assignmentResult = 'skipped_duplicate';
                        } else {
                            throw $e;
                        }
                    }

                    $row->update(['status' => 'committed', 'result' => ['assignment' => $assignmentResult]]);
                });
            } catch (\Throwable $e) {
                Log::error('Teaching load import commit failed', [
                    'import_id' => $this->importId,
                    'row_id' => $row->id,
                    'error' => $e->getMessage(),
                ]);
                $row->update([
                    'status' => 'error',
                    'messages' => array_merge(is_array($row->messages) ? $row->messages : [], [
                        ['level' => 'error', 'text' => 'Commit failed, see the log'],
                    ]),
                ]);
                $totals['failed']++;
            }
        }

        $statusCounts = $import->rows()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $import->update([
            'status' => 'completed',
            'totals' => [
                'created' => $statusCounts['committed'] ?? 0,
                'duplicate' => $statusCounts['duplicate'] ?? 0,
                'skipped' => $statusCounts['skipped'] ?? 0,
                'failed' => $statusCounts['error'] ?? 0,
            ],
            'completed_at' => now(),
        ]);

        AuditService::log($actor, 'import.committed', 'import', $import->id, null, array_merge(
            ['import_id' => $import->id],
            $import->totals ?? []
        ));
    }
}
