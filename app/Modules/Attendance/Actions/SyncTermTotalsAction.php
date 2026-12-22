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
     * Fills the term totals of one class from its registers. A blank field is filled whatever its source (the number then comes from the
     * registers, so its source becomes auto); a field that has a number is rewritten only when its source is auto. A typed or imported number
     * is never changed. A pupil with no counted school day has nothing to print, so no row is created and an auto number goes back to blank.
     * Nothing is audited when nothing changed. The audit keeps counts only.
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
                $target = $computed[$id]['days_of_school'] > 0 ? $computed[$id] : ['days_of_school' => null, 'days_absent' => null];
                $row = $stored->get($id);
                if ($row === null) {
                    if ($target['days_of_school'] !== null) {
                        $new[] = ['student_id' => $id, 'term_id' => $term->id] + $target + ['updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()];
                        $written += 2;
                    }

                    continue;
                }
                $changes = [];
                $fields = 0;
                foreach (ReportAttendance::FIELDS as $field) {
                    $value = $row->{$field};
                    if ($value === null) {
                        if ($target[$field] !== null) {
                            $changes[$field] = $target[$field];
                            $changes[$field.'_source'] = 'auto';
                            $fields++;
                        }
                    } elseif ($row->{$field.'_source'} !== 'auto') {
                        $kept++;
                    } elseif ($value !== $target[$field]) {
                        $changes[$field] = $target[$field];
                        $fields++;
                    }
                }
                if ($changes !== []) {
                    $row->update($changes + ['updated_by' => $actor->id]);
                    $written += $fields;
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
