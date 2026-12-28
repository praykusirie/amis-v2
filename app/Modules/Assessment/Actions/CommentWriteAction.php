<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Services\CardLock;
use App\Modules\Assessment\Services\CommentFreeze;
use App\Modules\Assessment\Support\CommentAudit;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * What every comment write shares: who may write for this class (and subject), the term's level, the open window,
 * and that each student is on the class list this year (the roster, not the class column, so a student who moved
 * is written for by the current homeroom teacher only). Locks and state checks run inside the transaction.
 */
abstract class CommentWriteAction
{
    /**
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id (subject comments only), cells
     * @param  Closure(LevelTerm, SchoolClass, ?Subject, User, list<array<string, mixed>>): list<array<string, mixed>>  $write  returns the response cells
     * @return array{cells: list<array<string, mixed>>}
     */
    protected function run(array $data, User $actor, bool $subjectKind, Closure $write): array
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $subject = $subjectKind ? Subject::findOrFail((int) $data['subject_id']) : null;
        $yearId = (int) $levelTerm->term->academic_year_id;

        $gate = Gate::forUser($actor);
        $subject === null
            ? $gate->authorize('writeOverall', [ReportComment::class, $class, $yearId])
            : $gate->authorize('writeSubject', [SubjectComment::class, $class, $subject, $yearId]);

        /** @var list<array<string, mixed>> $cells */
        $cells = array_values($data['cells']);
        $sent = [];
        foreach ($cells as $cell) {
            if (isset($sent[(int) $cell['student_id']])) {
                $this->refuse('cells', 'The same student was sent twice. No comments were saved.');
            }
            $sent[(int) $cell['student_id']] = true;
        }
        // A fixed order, so two saves on one class take their row locks the same way round.
        usort($cells, fn (array $a, array $b) => (int) $a['student_id'] <=> (int) $b['student_id']);

        $response = DB::transaction(function () use ($levelTerm, $class, $subject, $actor, $cells, $yearId, $write): array {
            // Deactivated since the request began: the policy read the user it was given.
            if (! User::whereKey($actor->id)->sharedLock()->value('is_active')) {
                throw new AuthorizationException;
            }
            $section = $class->yearGroup->section;
            if ($levelTerm->level !== EntryKinds::level($section->code)) {
                $this->refuse('class_id', 'This class does not use this term.');
            }
            if ($subject !== null) {
                if (EntryKinds::level($section->code) === 'primary') {
                    $this->refuse('class_id', 'Subject comments are not used in primary classes. Write the class comment instead.');
                }
                if ($subject->section_id !== $section->id || ! $subject->is_active) {
                    $this->refuse('subject_id', 'This subject is not taught in this class.');
                }
            }

            app(CommentFreeze::class)->assertWritable($levelTerm->id, $actor, array_map(fn (array $c) => (int) $c['student_id'], $cells));
            app(CardLock::class)->assertWritable($levelTerm->id, $section->id, array_map(fn (array $c) => (int) $c['student_id'], $cells));

            $roster = array_flip($subject === null
                ? MarkRoster::classStudentIds($class, $yearId)
                : MarkRoster::studentIds($class, $subject, $yearId));
            if (collect($cells)->contains(fn (array $c) => ! isset($roster[(int) $c['student_id']]))) {
                $this->refuse('cells', 'A student is not on this class list. No comments were saved.');
            }

            return $write($levelTerm, $class, $subject, $actor, $cells);
        }, 3);

        return ['cells' => $response];
    }

    protected function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * Cleans the text of each cell: line endings as \n, trimmed, blank as null (so a blank is "not written").
     *
     * @param  array<int|string, mixed>  $cells
     * @return list<array<string, mixed>>
     */
    protected function cleaned(array $cells): array
    {
        $out = [];
        foreach ($cells as $cell) {
            foreach (['class_teacher_notes', 'auto_comment', 'strengths', 'areas_for_improvement'] as $field) {
                if (array_key_exists($field, $cell) && is_string($cell[$field])) {
                    $text = trim(str_replace(["\r\n", "\r"], "\n", $cell[$field]));
                    $cell[$field] = $text === '' ? null : $text;
                }
            }
            if (isset($cell['framework_codes']) && is_array($cell['framework_codes'])) {
                $cell['framework_codes'] = array_values(array_map(fn ($c) => is_string($c) ? trim($c) : $c, $cell['framework_codes']));
            }
            $out[] = $cell;
        }

        return $out;
    }

    /**
     * Creates the row, or changes it when the version the page holds is the stored one. The same content again is a
     * resend: saved, version and audit untouched. Anything else from a stale page is a conflict.
     *
     * @param  class-string<ReportComment|SubjectComment>  $model
     * @param  array<string, int>  $where  the natural key
     * @param  array<string, mixed>  $values  the fields this cell writes
     * @return array{row: ReportComment|SubjectComment, status: string, written: bool}
     */
    protected function store(string $model, array $where, ReportComment|SubjectComment|null $current, array $values, int $version, User $actor, string $audit): array
    {
        $json = fn (array $v): array => array_map(fn ($x) => is_array($x) ? json_encode($x) : $x, $v);

        if ($current === null) {
            try {
                $row = $model::create($where + $values + ['version' => 1, 'entered_by' => $actor->id]);
            } catch (UniqueConstraintViolationException) {
                // Someone saved this cell since the page loaded; a locking read sees their row.
                $row = $model::with('enteredBy')->where($where)->lockForUpdate()->firstOrFail();

                return ['row' => $row, 'status' => $this->same($row, $values) ? 'saved' : 'conflict', 'written' => false];
            }
            AuditService::log($actor, $audit.'.created', $model, $row->id, null, CommentAudit::payload($row));

            return ['row' => $row, 'status' => 'saved', 'written' => true];
        }
        if ($this->same($current, $values)) {
            return ['row' => $current, 'status' => 'saved', 'written' => false];
        }
        if ((int) $current->version !== $version) {
            return ['row' => $current, 'status' => 'conflict', 'written' => false];
        }

        $before = CommentAudit::payload($current);
        $updated = $model::whereKey($current->id)->where('version', $version)->update($json($values) + ['version' => $version + 1, 'entered_by' => $actor->id]);
        if ($updated === 0) {
            return ['row' => $model::with('enteredBy')->whereKey($current->id)->lockForUpdate()->firstOrFail(), 'status' => 'conflict', 'written' => false];
        }
        $row = $model::with('enteredBy')->findOrFail($current->id);
        AuditService::log($actor, $audit.'.updated', $model, $row->id, $before, CommentAudit::payload($row));

        return ['row' => $row, 'status' => 'saved', 'written' => true];
    }

    /** @param  array<string, mixed>  $values */
    protected function same(ReportComment|SubjectComment $row, array $values): bool
    {
        foreach ($values as $field => $value) {
            if (json_encode($row->getAttribute($field)) !== json_encode($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deletes the row when the version the page holds is the stored one. Nothing stored is already cleared.
     *
     * @param  class-string<ReportComment|SubjectComment>  $model
     * @return array{status: string, version: int}
     */
    protected function remove(string $model, ReportComment|SubjectComment|null $current, int $version, User $actor, string $audit): array
    {
        if ($current === null) {
            return ['status' => 'cleared', 'version' => 0];
        }
        if ((int) $current->version !== $version || $model::whereKey($current->id)->where('version', $version)->delete() === 0) {
            return ['status' => 'conflict', 'version' => (int) $current->version];
        }
        AuditService::log($actor, $audit.'.cleared', $model, $current->id, CommentAudit::payload($current), null);

        return ['status' => 'cleared', 'version' => 0];
    }
}
