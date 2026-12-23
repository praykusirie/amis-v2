<?php

namespace App\Modules\Assessment\Actions;

use Illuminate\Support\Facades\DB;

/**
 * The ONLY writer of result_snapshots (write() for version 1, writeVersion() for a correction). A bulk insert skips the Immutable guard, so every snapshot (the release job and the Term 1 import)
 * goes through here, in the one shape: version 1, the calculator's output as CalculationService::results() returns it minus the keys
 * frozen() adds back. A pair that already has a snapshot is never touched (a correction is a later version, written elsewhere), and the
 * unique key plus insertOrIgnore make two writers on one pair harmless. No authorization and no audit: the caller does both.
 */
class WriteSnapshotsAction
{
    /** Keys CalculationService::frozen() adds back when it reads a snapshot, so they are not stored. */
    public const ADDED_BACK = ['result_type', 'scheme_version_id', 'source', 'mixed_versions', 'not_calculable'];

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $results  student id => subject id => result, as CalculationService::results() returns
     * @param  list<int>|null  $onlySubjectIds  write only these subjects (a section's), null for all
     * @return array{written: int, existing: int, skipped: list<int>, students: list<int>} skipped holds one student id per pair that cannot be frozen
     */
    public function write(int $levelTermId, array $results, ?int $createdBy, ?array $onlySubjectIds = null): array
    {
        $only = $onlySubjectIds === null ? null : array_flip($onlySubjectIds);
        $rows = [];
        $existing = 0;
        $skipped = [];
        $now = now();
        foreach ($results as $studentId => $subjects) {
            foreach ($subjects as $subjectId => $result) {
                if ($only !== null && ! isset($only[$subjectId])) {
                    continue;
                }
                if ($result['source'] === 'snapshot') {
                    $existing++;
                } elseif ($result['not_calculable'] || $result['mixed_versions'] || $result['scheme_version_id'] === null) {
                    $skipped[] = (int) $studentId;
                } else {
                    $rows[] = [
                        'student_id' => $studentId, 'subject_id' => $subjectId, 'level_term_id' => $levelTermId, 'snapshot_version' => 1,
                        'scheme_version_id' => $result['scheme_version_id'], 'result_type' => $result['result_type'],
                        'payload' => json_encode(array_diff_key($result, array_flip(self::ADDED_BACK))), 'created_by' => $createdBy,
                        'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }
        }

        $written = $rows === [] ? 0 : DB::table('result_snapshots')->insertOrIgnore($rows);

        return [
            'written' => $written,
            'existing' => $existing,
            'skipped' => $skipped,
            'students' => array_values(array_unique(array_map(fn (array $r) => (int) $r['student_id'], $rows))),
        ];
    }

    /**
     * One later version of one pair (a correction), in the same shape as write(). The unique key stops two corrections taking one version.
     *
     * @param  array<string, mixed>  $result  one CalculationService::liveResults() entry
     * @return int|null the new snapshot's id, or null when that version already exists
     */
    public function writeVersion(int $levelTermId, int $studentId, int $subjectId, array $result, int $version, int $createdBy): ?int
    {
        $now = now();
        $written = DB::table('result_snapshots')->insertOrIgnore([[
            'student_id' => $studentId, 'subject_id' => $subjectId, 'level_term_id' => $levelTermId, 'snapshot_version' => $version,
            'scheme_version_id' => $result['scheme_version_id'], 'result_type' => $result['result_type'],
            'payload' => json_encode(array_diff_key($result, array_flip(self::ADDED_BACK))), 'created_by' => $createdBy,
            'created_at' => $now, 'updated_at' => $now,
        ]]);

        return $written === 0 ? null : (int) DB::table('result_snapshots')
            ->where(['student_id' => $studentId, 'subject_id' => $subjectId, 'level_term_id' => $levelTermId, 'snapshot_version' => $version])->value('id');
    }
}
