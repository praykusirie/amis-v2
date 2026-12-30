<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Student;
use App\Modules\Portal\Support\PortalChild;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** A child's photo for their own guardian: the same private file the staff route serves, behind ParentChildPolicy, never cached. */
class PortalPhotoController extends Controller
{
    public function __invoke(Request $request, string $id): Response
    {
        $child = PortalChild::resolve($request, $id);
        $path = Student::whereKey($child['id'])->value('photo_path');
        abort_if(! $path || ! Storage::disk('private')->exists($path), 404);

        return response(Storage::disk('private')->get($path), 200, [
            'Content-Type' => Storage::disk('private')->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
