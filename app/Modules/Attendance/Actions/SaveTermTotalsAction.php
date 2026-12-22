<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Support\TermTotals;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveTermTotalsAction extends TermTotalsWriteAction
{
    /**
     * Sets one student's day totals by hand. Only the fields that are sent change, and each becomes 'manual' so a sync never touches it again.
     * The reason (10 or more characters) goes in the audit with the numbers; the audit holds no name.
     *
     * @param  array<string, mixed>  $data  class_id, term_id, student_id, days_of_school?, days_absent?, reason
     * @return array{student_id: int, days_of_school: ?int, days_absent: ?int, days_of_school_source: string, days_absent_source: string}
     */
    public function execute(array $data, User $actor): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $term = Term::findOrFail((int) $data['term_id']);
        $studentId = (int) $data['student_id'];
        $reason = trim((string) ($data['reason'] ?? ''));

        return DB::transaction(function () use ($actor, $class, $term, $studentId, $reason, $data): array {
            $this->prepare($actor, $class, $term, 'edit');

            if (mb_strlen($reason) < 10) {
                $this->refuse('reason', 'Give a reason of at least 10 characters.');
            }
            if (! in_array($studentId, TermTotals::studentIds($class, $term), true)) {
                $this->refuse('student_id', 'That student was not on this class list in this term.');
            }

            $sent = array_filter(
                array_intersect_key($data, array_flip(ReportAttendance::FIELDS)),
                fn ($v) => $v !== null && $v !== '',
            );
            if ($sent === []) {
                $this->refuse('days_of_school', 'Enter at least one number.');
            }

            $row = ReportAttendance::where('term_id', $term->id)->where('student_id', $studentId)->lockForUpdate()->first();
            $before = $this->snapshot($row);
            $after = [];
            foreach ($sent as $field => $value) {
                $after[$field] = (int) $value;
                $after[$field.'_source'] = 'manual';
            }
            $merged = $after + ($before ?? []);
            if (isset($merged['days_of_school'], $merged['days_absent']) && $merged['days_absent'] > $merged['days_of_school']) {
                $this->refuse('days_absent', 'Days absent cannot be more than days of school.');
            }

            if ($row === null) {
                try {
                    $row = ReportAttendance::create(['student_id' => $studentId, 'term_id' => $term->id, 'updated_by' => $actor->id] + $after);
                } catch (UniqueConstraintViolationException) {
                    $this->refuse('student_id', 'Someone else saved these totals a moment ago. Open the page again.');
                }
            } else {
                $row->update($after + ['updated_by' => $actor->id]);
            }
            $now = $this->snapshot($row->refresh());
            AuditService::log($actor, 'attendance.totals.edited', ReportAttendance::class, "{$studentId}:{$term->id}", $before, $now + ['class_id' => $class->id, 'term_id' => $term->id, 'reason' => $reason]);

            return ['student_id' => $studentId] + $now;
        }, 3);
    }

    /** @return array{days_of_school: ?int, days_absent: ?int, days_of_school_source: string, days_absent_source: string}|null */
    private function snapshot(?ReportAttendance $row): ?array
    {
        return $row === null ? null : $row->only(['days_of_school', 'days_absent', 'days_of_school_source', 'days_absent_source']);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
