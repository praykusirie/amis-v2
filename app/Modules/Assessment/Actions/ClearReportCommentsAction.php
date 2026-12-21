<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\Validator;

class ClearReportCommentsAction extends CommentWriteAction
{
    /**
     * Removes whole-report comments, with the same checks as a save. A comment is cleared only when the version
     * the page holds is the stored one; the audit row records the clear without the text.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, cells[student_id, version]
     * @return array{cells: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        Validator::make($data, [
            'cells' => ['required', 'array', 'min:1', 'max:500'],
            'cells.*.student_id' => ['required', 'integer'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
        ])->validate();

        return $this->run($data, $actor, false, function (LevelTerm $term, SchoolClass $class, ?Subject $subject, User $actor, array $cells): array {
            $ids = array_map(fn (array $c) => (int) $c['student_id'], $cells);
            $stored = ReportComment::where('level_term_id', $term->id)->whereIn('student_id', $ids)->lockForUpdate()->get()->keyBy('student_id');

            return array_map(function (array $cell) use ($stored, $actor): array {
                $r = $this->remove(ReportComment::class, $stored->get((int) $cell['student_id']), (int) $cell['version'], $actor, 'report_comment');

                return ['student_id' => (int) $cell['student_id']] + $r;
            }, $cells);
        });
    }
}
