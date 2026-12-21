<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Support\CommentLimits;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\Validator;

class SaveSubjectCommentsAction extends CommentWriteAction
{
    private const WRITABLE = ['auto_comment', 'comment_rule_id', 'strengths', 'areas_for_improvement', 'framework_codes'];

    /**
     * Saves one subject's comment for each student (secondary only). Each cell stands alone; a comment needs at
     * least one text field, so a blank cell is refused, not saved: clear it instead.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells[student_id, strengths, areas_for_improvement, auto_comment, framework_codes, version]
     * @return array{cells: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        $data['cells'] = $this->cleaned((array) ($data['cells'] ?? []));
        Validator::make($data, [
            'cells' => ['required', 'array', 'min:1', 'max:500'],
            'cells.*.student_id' => ['required', 'integer'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
        ] + CommentLimits::fieldRules('cells.*.'))->validate();

        return $this->run($data, $actor, true, function (LevelTerm $term, SchoolClass $class, ?Subject $subject, User $actor, array $cells): array {
            $ids = array_map(fn (array $c) => (int) $c['student_id'], $cells);
            $stored = SubjectComment::with('enteredBy')->where(['level_term_id' => $term->id, 'subject_id' => $subject->id])->whereIn('student_id', $ids)->lockForUpdate()->get()->keyBy('student_id');

            $out = [];
            foreach ($cells as $cell) {
                $studentId = (int) $cell['student_id'];
                $current = $stored->get($studentId);
                $values = array_intersect_key($cell, array_flip(self::WRITABLE));

                if (! $this->hasText($current, $values)) {
                    $out[] = ['student_id' => $studentId, 'status' => 'rejected', 'version' => (int) $cell['version'],
                        'message' => 'Write something in at least one of strengths, areas for improvement or the generated comment. To remove a comment, clear it.'];

                    continue;
                }
                $result = $this->store(SubjectComment::class, ['student_id' => $studentId, 'subject_id' => $subject->id, 'level_term_id' => $term->id], $current,
                    $values, (int) $cell['version'], $actor, 'subject_comment');
                $stored->put($studentId, $result['row']);
                $row = $result['row'];
                $out[] = [
                    'student_id' => $row->student_id, 'status' => $result['status'], 'strengths' => $row->strengths,
                    'areas_for_improvement' => $row->areas_for_improvement, 'auto_comment' => $row->auto_comment,
                    'version' => (int) $row->version, 'by' => $row->entered_by === $actor->id ? $actor->name : $row->enteredBy?->name,
                    'at' => $row->updated_at?->toIso8601String(),
                ];
            }

            return $out;
        });
    }

    /** @param  array<string, mixed>  $values */
    private function hasText(?SubjectComment $current, array $values): bool
    {
        foreach (['strengths', 'areas_for_improvement', 'auto_comment'] as $field) {
            $text = array_key_exists($field, $values) ? $values[$field] : $current?->getAttribute($field);
            if (is_string($text) && trim($text) !== '') {
                return true;
            }
        }

        return false;
    }
}
