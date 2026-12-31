<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The only way to a paper's file: found by the row's uuid, authorised, forced download, never cached, logged with ids only. */
class SubmissionFileController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(Request $request, ExaminationSubmission $paper): BinaryFileResponse
    {
        $this->authorize('download', $paper);
        abort_unless(Storage::disk('private')->exists($paper->file_path), 404);

        AuditService::log($request->user(), 'examinations.downloaded', 'examination_submission', $paper->id, null, ['status' => $paper->status]);

        // The teacher's own file name can name them, so someone who may not see who sent it gets the title instead.
        $name = ExamAccess::seesReview($request->user(), $paper) ? $paper->original_filename
            : (Str::slug($paper->title) ?: 'paper').'.'.pathinfo($paper->file_path, PATHINFO_EXTENSION);
        $response = response()->download(Storage::disk('private')->path($paper->file_path), $name, [
            'Content-Type' => $paper->file_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store',
        ]);

        return $response->setPrivate();
    }
}
