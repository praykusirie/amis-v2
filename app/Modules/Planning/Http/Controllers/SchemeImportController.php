<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Imports\Models\Import;
use App\Modules\Planning\Actions\CancelSchemeImportAction;
use App\Modules\Planning\Actions\CommitSchemeImportAction;
use App\Modules\Planning\Actions\StageSchemeImportAction;
use App\Modules\Planning\Exceptions\SchemeImportException;
use App\Modules\Planning\Http\Requests\StoreSchemeImportRequest;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\SchemeColumnMapper;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Upload an existing scheme (.xlsx or .csv): upload, map the columns, preview, import. Only the uploader sees an import (any other id is a 404), and the
 * class, subject and term are re-checked with writePair on every action. Scheme imports are invisible to the shared imports.* routes.
 */
class SchemeImportController extends Controller
{
    use AuthorizesRequests;

    private const TEMPLATES = [
        'secondary' => ['Week/Date', 'Topic/Unit', 'Objective', 'Activities', 'Resources/Reference', 'Remarks/Reflection'],
        'primary' => ['Week', 'Day', 'Topic', 'Subtopic', 'Lesson Objectives', 'Resources/Materials', 'Activities (CW / HW / Project)', 'Assessment Notes', 'Remarks'],
    ];

    public function create(Request $request): Response
    {
        [$class, $subject, $term] = $this->pairFromQuery($request);
        $this->authorize('writePair', [SchemeRow::class, $class, $subject, $term]);

        return Inertia::render('planning/import-upload', [
            'pair' => $this->pair($class, $subject, $term), 'daily' => $this->daily($class),
            'limits' => 'An Excel (.xlsx) or CSV file, up to 5 MB and 400 rows. Only the first sheet is read.',
        ]);
    }

    public function store(StoreSchemeImportRequest $request, StageSchemeImportAction $action): RedirectResponse
    {
        try {
            $import = $action->upload($request->file('file'), SchoolClass::findOrFail($request->integer('class_id')), Subject::findOrFail($request->integer('subject_id')), Term::findOrFail($request->integer('term_id')), $request->user());
        } catch (SchemeImportException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('planning.import.show', $import);
    }

    public function show(Request $request, Import $schemeImport): Response
    {
        [$class, $subject, $term] = $this->own($request, $schemeImport);
        $o = (array) $schemeImport->options;

        return Inertia::render('planning/import-preview', [
            'import' => ['id' => $schemeImport->id, 'totals' => $schemeImport->totals],
            'pair' => $this->pair($class, $subject, $term), 'daily' => (bool) $o['daily'],
            'headers' => $o['headers'] ?? [], 'fields' => SchemeColumnMapper::FIELDS, 'mapping' => $o['mapping'] ?? [], 'fill' => $o['fill'] ?? [],
            'mapping_error' => $o['mapping_error'] ?? null,
            'rows' => $schemeImport->rows()->orderBy('row_number')->get()->map(fn ($r) => [
                'id' => $r->id, 'line' => $r->row_number, 'status' => $r->status, 'week_no' => $r->payload['week_no'] ?? null, 'day_no' => $r->payload['day_no'] ?? 0,
                'row_type' => $r->payload['row_type'] ?? 'teaching', 'suggested' => (bool) ($r->payload['suggested'] ?? false),
                'topic' => Str::limit((string) ($r->payload['fields']['topic'] ?? ''), 120), 'messages' => $r->messages ?? [],
            ])->values()->all(),
        ]);
    }

    public function map(Request $request, Import $schemeImport, StageSchemeImportAction $action): RedirectResponse
    {
        $this->own($request, $schemeImport);
        $data = $request->validate([
            'mapping' => ['required', 'array'], 'mapping.*' => ['nullable'],
            'fill_week' => ['boolean'], 'fill_day' => ['boolean'], 'fill_text' => ['boolean'],
        ]);
        try {
            $action->stage($schemeImport, $data['mapping'], ['fill_week' => (bool) ($data['fill_week'] ?? false), 'fill_day' => (bool) ($data['fill_day'] ?? false), 'fill_text' => (bool) ($data['fill_text'] ?? false)], $request->user());
        } catch (SchemeImportException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }

        return redirect()->route('planning.import.show', $schemeImport);
    }

    public function commit(Request $request, Import $schemeImport, CommitSchemeImportAction $action): RedirectResponse
    {
        [$class, $subject, $term] = $this->own($request, $schemeImport);
        $data = $request->validate(['types' => ['nullable', 'array'], 'types.*' => ['string', 'in:'.implode(',', SchemeRow::ROW_TYPES)]]);
        try {
            $n = $action->execute($schemeImport, $data['types'] ?? [], $request->user());
        } catch (SchemeImportException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }

        return redirect()->route('planning.schemes.show', ['class' => $class->id, 'subject' => $subject->id, 'term' => $term->id])
            ->with('message', "Imported as drafts: {$n['filled']} filled, {$n['created']} added, {$n['skipped']} left as they were.");
    }

    public function cancel(Request $request, Import $schemeImport, CancelSchemeImportAction $action): RedirectResponse
    {
        [$class, $subject, $term] = $this->own($request, $schemeImport);
        $action->execute($schemeImport, $request->user());

        return redirect()->route('planning.schemes.show', ['class' => $class->id, 'subject' => $subject->id, 'term' => $term->id])->with('message', 'Upload discarded.');
    }

    /** A header-only CSV with the labels teachers already use. */
    public function template(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', SchemeRow::class);
        $level = $request->query('level');
        abort_unless(is_string($level) && isset(self::TEMPLATES[$level]), 404);

        return response()->streamDownload(function () use ($level): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::TEMPLATES[$level]);
            fclose($out);
        }, "scheme-of-work-{$level}.csv", ['Content-Type' => 'text/csv', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * The uploader's own, still open import, and permission to write its pair. Any other import is a 404.
     *
     * @return array{0: SchoolClass, 1: Subject, 2: Term}
     */
    private function own(Request $request, Import $import): array
    {
        abort_unless($import->type === 'scheme' && $import->user_id === $request->user()->id && ! in_array($import->status, ['completed', 'cancelled'], true), 404);
        $o = (array) $import->options;
        $pair = [SchoolClass::findOrFail($o['class_id']), Subject::findOrFail($o['subject_id']), Term::findOrFail($o['term_id'])];
        $this->authorize('writePair', [SchemeRow::class, ...$pair]);

        return $pair;
    }

    /** @return array{0: SchoolClass, 1: Subject, 2: Term} */
    private function pairFromQuery(Request $request): array
    {
        $ids = [];
        foreach (['class', 'subject', 'term'] as $key) {
            $v = $request->query($key);
            abort_unless(is_string($v) && ctype_digit($v), 404);
            $ids[$key] = (int) $v;
        }

        return [SchoolClass::findOrFail($ids['class']), Subject::findOrFail($ids['subject']), Term::findOrFail($ids['term'])];
    }

    /** @return array{class_id: int, subject_id: int, term_id: int, class: string, subject: string, term: string} */
    private function pair(SchoolClass $class, Subject $subject, Term $term): array
    {
        return ['class_id' => $class->id, 'subject_id' => $subject->id, 'term_id' => $term->id, 'class' => $class->display_name, 'subject' => $subject->name, 'term' => $term->name];
    }

    private function daily(SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');

        return EntryKinds::level($class->yearGroup->section->code) === 'primary';
    }
}
