<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Planning\Exceptions\SchemeImportException;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Step three: write the previewed rows as DRAFTS. "Set up this term" runs first (idempotent; it adds the holiday rows from school closures). An empty
 * skeleton row is filled; a row that already has text, is not a draft or is a holiday row is never touched; a missing row is created. The same file
 * run twice creates and fills nothing the second time. Audit holds ids and counts only.
 */
class CommitSchemeImportAction
{
    public function __construct(private readonly SetUpSchemeAction $setUp) {}

    /**
     * @param  array<int|string, mixed>  $types  import row id => row type chosen in the preview
     * @return array{filled: int, created: int, skipped: int}
     *
     * @throws SchemeImportException
     */
    public function execute(Import $import, array $types, User $actor): array
    {
        $o = (array) $import->options;
        [$class, $subject, $term] = [SchoolClass::findOrFail($o['class_id']), Subject::findOrFail($o['subject_id']), Term::findOrFail($o['term_id'])];
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, $class, $subject, $term]);
        if ($import->user_id !== $actor->id || $import->type !== 'scheme' || $import->status !== 'ready') {
            throw new SchemeImportException('This upload is not ready to import.');
        }
        if (($o['mapping_error'] ?? null) !== null) {
            throw new SchemeImportException((string) $o['mapping_error']);
        }

        $this->setUp->execute($class, $subject, $term, $actor);

        $counts = DB::transaction(function () use ($import, $types, $class, $subject, $term, $actor): array {
            $locked = Import::whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'ready') {
                throw new SchemeImportException('This upload was already imported or cancelled.');
            }
            $counts = ['filled' => 0, 'created' => 0, 'skipped' => 0];
            foreach ($locked->rows()->where('status', 'new')->orderBy('row_number')->get() as $row) {
                $counts[$this->apply($row, $types[$row->id] ?? null, $class, $subject, $term, $actor)]++;
            }
            $locked->update(['status' => 'completed', 'completed_at' => now(), 'totals' => array_merge((array) $locked->totals, $counts)]);

            return $counts;
        });

        $this->discard($import);
        AuditService::log($actor, 'scheme.import_committed', 'import', $import->id, null, $counts + ['class_id' => $class->id, 'subject_id' => $subject->id, 'term_id' => $term->id]);

        return $counts;
    }

    /** @return 'filled'|'created'|'skipped' */
    private function apply(ImportRow $row, mixed $chosen, SchoolClass $class, Subject $subject, Term $term, User $actor): string
    {
        $p = (array) $row->payload;
        $type = is_string($chosen) && in_array($chosen, SchemeRow::ROW_TYPES, true) ? $chosen : $p['row_type'];
        $fields = (array) $p['fields'];
        $skip = fn (string $why): string => $this->mark($row, 'skipped', $why);
        if ($type === 'teaching' && trim((string) ($fields['topic'] ?? '')) === '') {
            return $skip('The topic is empty.');
        }

        $existing = SchemeRow::where(['term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'week_no' => $p['week_no'], 'day_no' => $p['day_no']])->lockForUpdate()->first();
        $data = $fields + ['row_type' => $type];
        if ($existing === null) {
            SchemeRow::create($data + [
                'academic_year_id' => $term->academic_year_id, 'term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
                'week_no' => $p['week_no'], 'day_no' => $p['day_no'], 'status' => 'draft', 'owner_id' => $actor->id, 'created_by' => $actor->id, 'updated_by' => $actor->id, 'version' => 1,
            ]);

            return $this->mark($row, 'created');
        }
        $hasText = collect(SchemeRow::TEXT_FIELDS)->contains(fn (string $f) => trim((string) $existing->{$f}) !== '');
        if ($existing->row_type === 'holiday' || $existing->status !== 'draft' || $hasText) {
            return $skip('The row already exists and is left as it is.');
        }
        $existing->forceFill($data + ['owner_id' => $actor->id, 'updated_by' => $actor->id, 'version' => $existing->version + 1])->save();

        return $this->mark($row, 'filled');
    }

    /** @return 'filled'|'created'|'skipped' */
    private function mark(ImportRow $row, string $result, ?string $why = null): string
    {
        $row->update(['status' => $result === 'skipped' ? 'skipped' : 'committed', 'result' => ['result' => $result, 'why' => $why]]);

        return $result;
    }

    /** Delete the uploaded file and the row text: nothing of the file is kept once the import is done or cancelled. */
    public function discard(Import $import): void
    {
        if ($import->stored_path !== '') {
            Storage::disk('private')->delete($import->stored_path);
        }
        $import->rows()->update(['payload' => null]);
        $import->update(['stored_path' => '']);
    }
}
