<?php

namespace App\Modules\Imports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Http\Controllers\ConfirmsPassword;
use App\Modules\Imports\Http\Requests\StoreImportRequest;
use App\Modules\Imports\Http\Requests\StoreStaffImportRequest;
use App\Modules\Imports\Http\Requests\StoreTeachingLoadImportRequest;
use App\Modules\Imports\Jobs\CommitStaffImportJob;
use App\Modules\Imports\Jobs\CommitStudentImportJob;
use App\Modules\Imports\Jobs\CommitTeachingLoadImportJob;
use App\Modules\Imports\Jobs\ValidateStaffImportJob;
use App\Modules\Imports\Jobs\ValidateStudentImportJob;
use App\Modules\Imports\Jobs\ValidateTeachingLoadImportJob;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Support\StaffRoleColumns;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ImportController extends Controller
{
    use AuthorizesRequests;
    use ConfirmsPassword;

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

        return redirect()->route('imports.show', $import)->with('message', 'File uploaded. Validation is running.');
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
                'type' => $import->type,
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

    // ── Staff import ─────────────────────────────────────────────────────────

    public function staffCreate(): InertiaResponse
    {
        $this->authorize('create', [Import::class, 'staff']);

        return Inertia::render('imports/staff-upload');
    }

    public function staffStore(StoreStaffImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $storedPath = $file->store('imports', 'private');

        // Same rules as the access screen: handing out admin, or changing roles or sections of existing staff,
        // needs a recent password, and a reason for the changes.
        $asks = StaffRoleColumns::scan(
            Storage::disk('private')->path($storedPath),
            array_flip(array_map('strtolower', User::pluck('email')->all())),
        );
        $changesAccess = $request->boolean('update_roles') || $asks['sections'];
        $reason = trim((string) $request->input('reason'));

        if ($changesAccess && mb_strlen($reason) < 10) {
            Storage::disk('private')->delete($storedPath);

            return back()->withErrors(['reason' => 'Give a reason of at least 10 characters for role or section changes.']);
        }

        if (($changesAccess || $asks['admin']) && ! $this->passwordRecentlyConfirmed($request)) {
            Storage::disk('private')->delete($storedPath);

            return redirect()->guest(route('password.confirm'));
        }

        $import = Import::create([
            'type' => 'staff',
            'user_id' => $request->user()->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'uploaded',
            'options' => [
                'send_now' => $request->boolean('send_now'),
                'update_roles' => $request->boolean('update_roles'),
                'reason' => $changesAccess ? $reason : null,
            ],
        ]);

        AuditService::log($request->user(), 'import.created', 'import', $import->id, null,
            ['import_id' => $import->id, 'type' => 'staff']
        );

        ValidateStaffImportJob::dispatch($import->id, $request->user()->id);

        return redirect()->route('imports.show', $import)->with('message', 'File uploaded. Validation is running.');
    }

    // ── Teaching-load import ──────────────────────────────────────────────────

    public function teachingLoadCreate(): InertiaResponse
    {
        $this->authorize('create', [Import::class, 'teaching_load']);

        return Inertia::render('imports/teaching-load-upload');
    }

    public function teachingLoadStore(StoreTeachingLoadImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $storedPath = $file->store('imports', 'private');

        $import = Import::create([
            'type' => 'teaching_load',
            'user_id' => $request->user()->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'uploaded',
            'options' => [],
        ]);

        AuditService::log($request->user(), 'import.created', 'import', $import->id, null,
            ['import_id' => $import->id, 'type' => 'teaching_load']
        );

        ValidateTeachingLoadImportJob::dispatch($import->id, $request->user()->id);

        return redirect()->route('imports.show', $import)->with('message', 'File uploaded. Validation is running.');
    }

    // ── Shared commit (dispatches the right job by type) ─────────────────────

    public function commit(Request $request, Import $import): RedirectResponse
    {
        $this->authorize('create', [Import::class, $import->type]);

        // The password check happens at upload, so a file is committed by its uploader only.
        // Not a policy rule: Gate::before would let a super_admin past it.
        abort_if($import->user_id !== $request->user()->id, 403);

        if (! in_array($import->status, ['ready'], true)) {
            return back()->withErrors(['import' => 'Import is not ready to commit.']);
        }

        $committable = $import->rows()->whereIn('status', ['new', 'update'])->exists();
        if (! $committable) {
            return back()->withErrors(['import' => 'No committable rows.']);
        }

        match ($import->type) {
            'staff' => CommitStaffImportJob::dispatch($import->id, $request->user()->id),
            'teaching_load' => CommitTeachingLoadImportJob::dispatch($import->id, $request->user()->id),
            default => CommitStudentImportJob::dispatch($import->id, $request->user()->id),
        };

        return redirect()->route('imports.result', $import)->with('message', 'Commit started. You can leave this page; the result stays available.');
    }

    public function result(Request $request, Import $import): InertiaResponse
    {
        $this->authorize('view', $import);

        return Inertia::render('imports/result', [
            'import' => [
                'id' => $import->id,
                'type' => $import->type,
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

        $cancelRedirect = match ($import->type) {
            'staff' => redirect()->route('imports.staff.create'),
            'teaching_load' => redirect()->route('imports.teaching-load.create'),
            default => redirect()->route('imports.students.create'),
        };

        return $cancelRedirect->with('message', 'Import cancelled.');
    }

    public function exportErrors(Request $request, Import $import): Response
    {
        $this->authorize('view', $import);

        $rows = $import->rows()->whereNotIn('status', ['committed', 'updated'])->get();

        $output = fopen('php://temp', 'r+');

        [$csvHeaders, $rowBuilder] = $this->exportErrorsConfig($import->type);
        fputcsv($output, $csvHeaders);

        foreach ($rows as $row) {
            $payload = is_array($row->payload) ? $row->payload : [];
            $messages = collect($row->messages ?? [])->pluck('text')->implode('; ');
            $cells = $rowBuilder($row->row_number, $payload, $row->status, $messages);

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

    /**
     * Returns CSV headers and a row builder closure for the given import type.
     *
     * @return array{string[], \Closure(int, array<string,mixed>, string, string): array<mixed>}
     */
    private function exportErrorsConfig(string $type): array
    {
        return match ($type) {
            'staff' => [
                ['Row', 'Email', 'Full Name', 'Status', 'Messages'],
                fn (int $n, array $p, string $s, string $m) => [$n, $p['email'] ?? '', $p['full_name'] ?? '', $s, $m],
            ],
            'teaching_load' => [
                ['Row', 'Teacher', 'Subject', 'Class', 'Status', 'Messages'],
                fn (int $n, array $p, string $s, string $m) => [$n, $p['teacher_name'] ?? '', $p['subject_name'] ?? '', $p['class_name'] ?? '', $s, $m],
            ],
            default => [
                ['Row', 'Admission Number', 'First Name', 'Last Name', 'Status', 'Messages'],
                fn (int $n, array $p, string $s, string $m) => [$n, $p['admission_number'] ?? '', $p['first_name'] ?? '', $p['last_name'] ?? '', $s, $m],
            ],
        };
    }
}
