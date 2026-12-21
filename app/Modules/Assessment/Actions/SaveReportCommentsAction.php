<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Support\CommentLimits;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\Validator;

class SaveReportCommentsAction extends CommentWriteAction
{
    private const WRITABLE = ['class_teacher_notes', 'auto_comment', 'comment_rule_id', 'strengths', 'areas_for_improvement', 'framework_codes'];

    /**
     * Saves the whole-report comment of each student. The text of every cell is checked first, so one bad cell
     * saves nothing. After that each cell stands alone: a stale version stops that cell, not the others.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, cells[student_id, class_teacher_notes, (other fields), version]
     * @return array{cells: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        $data['cells'] = $this->cleaned((array) ($data['cells'] ?? []));
        $level = EntryKinds::level(SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id'])->yearGroup->section->code);
        Validator::make($data, [
            'cells' => ['required', 'array', 'min:1', 'max:500'],
            'cells.*.student_id' => ['required', 'integer'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
        ] + CommentLimits::overallRules($level, 'cells.*.'))->validate();

        return $this->run($data, $actor, false, function (LevelTerm $term, SchoolClass $class, ?Subject $subject, User $actor, array $cells): array {
            $ids = array_map(fn (array $c) => (int) $c['student_id'], $cells);
            $stored = ReportComment::with('enteredBy')->where('level_term_id', $term->id)->whereIn('student_id', $ids)->lockForUpdate()->get()->keyBy('student_id');

            $out = [];
            foreach ($cells as $cell) {
                $studentId = (int) $cell['student_id'];
                $result = $this->store(ReportComment::class, ['student_id' => $studentId, 'level_term_id' => $term->id], $stored->get($studentId),
                    array_intersect_key($cell, array_flip(self::WRITABLE)), (int) $cell['version'], $actor, 'report_comment');
                $stored->put($studentId, $result['row']);
                $out[] = $this->cell($result['row'], $result['status'], $actor);
            }

            return $out;
        });
    }

    /** @return array<string, mixed> */
    private function cell(ReportComment $row, string $status, User $actor): array
    {
        return [
            'student_id' => $row->student_id, 'status' => $status, 'class_teacher_notes' => $row->class_teacher_notes,
            'version' => (int) $row->version, 'by' => $row->entered_by === $actor->id ? $actor->name : $row->enteredBy?->name,
            'at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
