<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Support\TermTotals;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

class SyncTermTotalsAction extends TermTotalsWriteAction
{
    /**
     * Fills the term totals of one class from its registers. Only a field whose source is 'auto' is written; a manual or legacy field
     * is left as it is even when blank. Nothing is written when nothing changed, and then nothing is audited. The audit keeps counts only.
     *
     * @return array{students: int, created: int, written: int, kept: int}
     */
    public function execute(int $classId, int $termId, User $actor): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail($classId);
        $term = Term::findOrFail($termId);

        return DB::transaction(function () use ($actor, $class, $term): array {
            $this->prepare($actor, $class, $term, 'sync');

            $ids = TermTotals::studentIds($class, $term);
            $computed = TermTotals::compute($term, $ids);
            $stored = ReportAttendance::where('term_id', $term->id)->whereIn('student_id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('student_id');

            $new = [];
            $written = 0;
            $kept = 0;
            foreach ($ids as $id) {
                $row = $stored->get($id);
                if ($row === null) {
                    $new[] = ['student_id' => $id, 'term_id' => $term->id] + $computed[$id] + ['updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()];
                    $written += 2;

                    continue;
                }
                $changes = [];
                foreach (ReportAttendance::FIELDS as $field) {
                    if ($row->{$field.'_source'} !== 'auto') {
                        $kept++;
                    } elseif ($row->{$field} !== $computed[$id][$field]) {
                        $changes[$field] = $computed[$id][$field];
                    }
                }
                if ($changes !== []) {
                    $row->update($changes + ['updated_by' => $actor->id]);
                    $written += count($changes);
                }
            }
            if ($new !== []) {
                ReportAttendance::insert($new);
            }

            $result = ['students' => count($ids), 'created' => count($new), 'written' => $written, 'kept' => $kept];
            if ($written > 0) {
                AuditService::log($actor, 'attendance.totals.synced', ReportAttendance::class, "{$class->id}:{$term->id}", null, $result + ['class_id' => $class->id, 'term_id' => $term->id]);
            }

            return $result;
        }, 3);
    }
}
