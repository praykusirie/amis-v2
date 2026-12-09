<?php

namespace App\Modules\Imports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Http\Requests\StoreImportRequest;
use App\Modules\Imports\Jobs\CommitStudentImportJob;
use App\Modules\Imports\Jobs\ValidateStudentImportJob;
use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ImportController extends Controller
{
    use AuthorizesRequests;

    public function create(): InertiaResponse
    {
        $this->authorize('create', Import::class);

        $classes = SchoolClass::with('yearGroup.section')
            ->where('is_active', true)
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->display_name]);

        return Inertia::render('imports/upload', ['classes' => $classes]);
    }

    public function store(StoreImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $storedPath = $file->store('imports', 'private');

        $import = Import::create([
            'type' => 'students',
            'user_id' => $request->user()->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'uploaded',
            'options' => [
                'default_class_id' => $request->input('default_class_id'),
                'update_contacts_only' => (bool) $request->boolean('update_contacts_only'),
            ],
        ]);

        AuditService::log($request->user(), 'import.created', 'import', $import->id, null,
            ['import_id' => $import->id, 'type' => 'students']
        );

        ValidateStudentImportJob::dispatch($import->id, $request->user()->id);

        return redirect()->route('imports.show', $import)->with('success', 'File uploaded. Validation is running.');
    }

    public function show(Request $request, Import $import): InertiaResponse
    {
        $this->authorize('view', $import);

        $rows = $import->rows()
            ->orderBy('row_number')
            ->get(['id', 'row_number', 'status', 'messages', 'payload']);

        return Inertia::render('imports/preview', [
            'import' => [
                'id' => $import->id,
                'status' => $import->status,
                'totals' => $import->totals,
                'original_filename' => $import->original_filename,
                'options' => $import->options,
            ],
            'rows' => $rows,
        ]);
    }

    public function status(Request $request, Import $import): JsonResponse
    {
        $this->authorize('view', $import);

        return response()->json([
            'status' => $import->status,
            'totals' => $import->totals,
        ]);
    }

    public function commit(Request $request, Import $import): RedirectResponse
    {
        $this->authorize('create', Import::class);

        if (! in_array($import->status, ['ready'], true)) {
            return back()->withErrors(['import' => 'Import is not ready to commit.']);
        }

        $committable = $import->rows()->whereIn('status', ['new', 'update'])->exists();
        if (! $committable) {
            return back()->withErrors(['import' => 'No committable rows.']);
        }

        CommitStudentImportJob::dispatch($import->id, $request->user()->id);

        return redirect()->route('imports.result', $import)->with('success', 'Commit started. Refresh to see results.');
    }

    public function result(Request $request, Import $import): InertiaResponse
    {
        $this->authorize('view', $import);

        return Inertia::render('imports/result', [
            'import' => [
                'id' => $import->id,
                'status' => $import->status,
                'totals' => $import->totals,
                'original_filename' => $import->original_filename,
            ],
        ]);
    }

    public function cancel(Request $request, Import $import): RedirectResponse
    {
        $this->authorize('cancel', $import);

        if (! in_array($import->status, ['uploaded', 'validating', 'ready'], true)) {
            return back()->withErrors(['import' => 'Cannot cancel at this stage.']);
        }

        $import->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        AuditService::log($request->user(), 'import.cancelled', 'import', $import->id, null,
            ['import_id' => $import->id]
        );

        return redirect()->route('imports.students.create')->with('success', 'Import cancelled.');
    }

    public function exportErrors(Request $request, Import $import): Response
    {
        $this->authorize('view', $import);

        $rows = $import->rows()->whereNotIn('status', ['committed'])->get();

        $output = fopen('php://temp', 'r+');

        // Headers
        fputcsv($output, [
            'Row',
            'Admission Number',
            'First Name',
            'Last Name',
            'Status',
            'Messages',
        ]);

        foreach ($rows as $row) {
            $payload = is_array($row->payload) ? $row->payload : [];
            $messages = collect($row->messages ?? [])->pluck('text')->implode('; ');
            $cells = [
                $row->row_number,
                $payload['admission_number'] ?? '',
                $payload['first_name'] ?? '',
                $payload['last_name'] ?? '',
                $row->status,
                $messages,
            ];

            // Formula injection prefix
            $cells = array_map(function ($cell) {
                $cell = (string) $cell;
                if (strlen($cell) > 0 && in_array($cell[0], ['=', '+', '-', '@'], true)) {
                    return "'".$cell;
                }

                return $cell;
            }, $cells);

            fputcsv($output, $cells);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        $filename = 'import-errors-'.$import->id.'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function template(): Response
    {
        $headers = [
            'admission_number', 'first_name', 'last_name', 'date_of_birth', 'gender',
            'nationality', 'house', 'class_name',
            'guardian1_name', 'guardian1_phone', 'guardian1_whatsapp', 'guardian1_email',
            'guardian2_name', 'guardian2_phone', 'guardian2_email',
        ];

        $example1 = ['AMI001', 'Alice', 'Mwangi', '15/03/2015', 'F', 'Tanzanian', 'Red', 'Year 3A', 'Jane Mwangi', '0712345678', '0712345678', 'jane@example.com', '', '', ''];
        $example2 = ['AMI002', 'Bob', 'Kimani', '22/07/2014', 'M', 'Kenyan', 'Blue', 'Year 4B', 'John Kimani', '0787654321', '', 'john@example.com', '', '', ''];

        $output = fopen('php://temp', 'r+');
        fputcsv($output, $headers);
        fputcsv($output, $example1);
        fputcsv($output, $example2);
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="students-import-template.csv"',
        ]);
    }
}
