<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditService;
use App\Modules\Portal\Support\PortalChild;
use App\Modules\Portal\Support\PortalHomework;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Parent download. Child id, post uuid and file uuid are resolved together: the child must be the guardian's own, the post active and aimed at that
 * child, the file not detached. Any miss is a 404. Forced download, server-verified type, no sniffing, no caching; audited with ids only.
 */
class PortalHomeworkFileController extends Controller
{
    public function __invoke(Request $request, string $id, string $post, string $file, PortalHomework $homework): BinaryFileResponse
    {
        $child = PortalChild::resolve($request, $id);
        $attachment = $homework->file($child['id'], $post, $file);
        abort_if($attachment === null || ! Storage::disk('private')->exists($attachment->stored_path), 404);

        AuditService::log($request->user(), 'homework.portal_downloaded', 'homework_attachment', $attachment->id, null, ['child_id' => $child['id'], 'post_id' => $attachment->homework_post_id]);

        return response()->download(Storage::disk('private')->path($attachment->stored_path), $attachment->display_name, [
            'Content-Type' => $attachment->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
        ]);
    }
}
