<?php

namespace App\Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditService;
use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Staff download. The file is found from the post uuid AND the attachment uuid together, so a mismatched pair is a 404; no path ever comes from
 * the URL. Always a forced download, with the server-verified type, nosniff and no caching. Every download is audited with ids only.
 */
class HomeworkAttachmentController extends Controller
{
    use AuthorizesRequests;

    public function download(Request $request, HomeworkPost $post, string $attachment): BinaryFileResponse
    {
        $this->authorize('download', $post);
        $file = HomeworkAttachment::where('uuid', $attachment)->where('homework_post_id', $post->id)->whereNull('detached_at')->first();
        abort_if($file === null || ! Storage::disk('private')->exists($file->stored_path), 404);

        AuditService::log($request->user(), 'homework.downloaded', 'homework_attachment', $file->id, null, ['post_id' => $post->id]);

        return response()->download(Storage::disk('private')->path($file->stored_path), $file->display_name, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
        ]);
    }
}
