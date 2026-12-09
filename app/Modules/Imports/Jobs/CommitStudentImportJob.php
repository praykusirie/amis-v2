<?php

namespace App\Modules\Imports\Jobs;

use App\Models\User;
use App\Modules\Core\Actions\StoreStudentAction;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\LinkGuardianAction;
use App\Modules\Identity\Actions\StoreGuardianAction;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Services\GuardianMatcher;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class CommitStudentImportJob implements ShouldQueue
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

        Gate::forUser($actor)->authorize('create', Import::class);

        $import->update(['status' => 'committing']);

        $totals = ['created' => 0, 'linked' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

        $rows = $import->rows()->whereIn('status', ['new', 'update', 'committed'])->get();

        foreach ($rows as $row) {
            // Idempotent: already committed → skip
            if ($row->status === 'committed') {
                $totals['skipped']++;

                continue;
            }

            try {
                DB::transaction(function () use ($row, $actor, &$totals) {
                    $payload = $row->payload ?? [];

                    if ($row->status === 'update') {
                        // update_contacts_only: only touch guardian data
                        $result = $this->commitGuardiansOnly($row, $actor, $payload);
                        $totals['updated']++;
                    } else {
                        $result = $this->commitNewStudent($row, $actor, $payload);
                        $totals['created']++;
                        $totals['linked'] += count($result['guardian_ids'] ?? []);
                    }

                    $row->update(['status' => 'committed', 'result' => $result]);
                });
            } catch (\Throwable $e) {
                Log::error('Import commit failed', [
                    'import_id' => $this->importId,
                    'row_id' => $row->id,
                    'exception' => $e->getMessage(),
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

        // Recompute from full row state so repeat commits show accurate totals.
        $committed = $import->rows()->where('status', 'committed')->get(['payload']);
        $totals['created'] = $committed->filter(
            fn ($r) => empty((is_array($r->payload) ? $r->payload : [])['existing_student_id'])
        )->count();
        $totals['updated'] = $committed->count() - $totals['created'];
        $totals['failed'] = $import->rows()->where('status', 'error')->count();

        $import->update([
            'status' => 'completed',
            'totals' => $totals,
            'completed_at' => now(),
        ]);

        AuditService::log($actor, 'import.committed', 'import', $import->id, null, array_merge(
            ['import_id' => $import->id],
            $totals
        ));
    }

    /** @param  array<string, mixed>  $payload
     * @return array<string, mixed> */
    private function commitNewStudent(ImportRow $row, User $actor, array $payload): array
    {
        $storeStudent = new StoreStudentAction;
        $student = $storeStudent->execute([
            'admission_number' => $payload['admission_number'],
            'first_name' => $payload['first_name'],
            'last_name' => $payload['last_name'],
            'date_of_birth' => $payload['date_of_birth'],
            'gender' => $payload['gender'],
            'nationality' => $payload['nationality'] ?? '',
            'house' => $payload['house'] ?? null,
            'class_id' => $payload['class_id'],
        ], $actor);

        $guardianIds = [];
        foreach (['guardian1', 'guardian2'] as $slot) {
            if (empty($payload[$slot])) {
                continue;
            }
            $gId = $this->storeOrLinkGuardian($payload[$slot], $student, $actor);
            if ($gId) {
                $guardianIds[] = $gId;
            }
        }

        return ['student_id' => $student->id, 'guardian_ids' => $guardianIds];
    }

    /** @param  array<string, mixed>  $payload
     * @return array<string, mixed> */
    private function commitGuardiansOnly(ImportRow $row, User $actor, array $payload): array
    {
        $studentId = $payload['existing_student_id'];
        $student = Student::findOrFail($studentId);

        $guardianIds = [];
        foreach (['guardian1', 'guardian2'] as $slot) {
            if (empty($payload[$slot])) {
                continue;
            }
            $gId = $this->storeOrLinkGuardian($payload[$slot], $student, $actor);
            if ($gId) {
                $guardianIds[] = $gId;
            }
        }

        return ['student_id' => $studentId, 'guardian_ids' => $guardianIds];
    }

    /**
     * Store a new guardian or link an existing one; returns guardian id or null.
     *
     * @param  array<string, mixed>  $gData
     */
    private function storeOrLinkGuardian(array $gData, Student $student, User $actor): ?int
    {
        if (! empty($gData['matched_guardian_id'])) {
            $guardian = Guardian::findOrFail($gData['matched_guardian_id']);
            (new LinkGuardianAction)->execute($student, $guardian, ['is_primary' => false], $actor);

            return $guardian->id;
        }

        if (empty($gData['name']) && empty($gData['phone']) && empty($gData['email'])) {
            return null;
        }

        // Re-query DB at commit time: a sibling earlier in this batch may have already created the guardian.
        $liveMatch = GuardianMatcher::findMatches($gData['phone'] ?? null, $gData['email'] ?? null)->first();
        if ($liveMatch) {
            (new LinkGuardianAction)->execute($student, $liveMatch, ['is_primary' => false], $actor);

            return $liveMatch->id;
        }

        $guardian = (new StoreGuardianAction)->execute([
            'full_name' => $gData['name'] ?? 'Unknown',
            'phone' => $gData['phone'] ?? null,
            'whatsapp' => $gData['whatsapp'] ?? null,
            'email' => $gData['email'] ?? null,
            'preferred_channel' => 'sms',
            'receive_reports' => true,
            'is_primary' => false,
            'confirm_match_id' => null,
        ], $actor);

        (new LinkGuardianAction)->execute($student, $guardian, ['is_primary' => false], $actor);

        return $guardian->id;
    }
}
