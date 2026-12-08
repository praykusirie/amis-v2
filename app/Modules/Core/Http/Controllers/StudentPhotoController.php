<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentPhotoController extends Controller
{
    use AuthorizesRequests;

    private const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const MAX_SIZE_KB = 2048;

    public function show(Student $student): Response
    {
        $this->authorize('view', $student);

        $path = $student->photo_path;

        if (! $path || ! Storage::disk('private')->exists($path)) {
            abort(404);
        }

        $contents = Storage::disk('private')->get($path);

        return response($contents, 200, [
            'Content-Type' => Storage::disk('private')->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('updatePhoto', $student);

        $request->validate([
            'photo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_SIZE_KB,
            ],
        ]);

        $file = $request->file('photo');

        if (! in_array($file->getMimeType(), self::ALLOWED_MIMES, true)) {
            return back()->withErrors(['photo' => 'The file must be a JPG, PNG, or WebP image.']);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return back()->withErrors(['photo' => 'The file extension is not allowed.']);
        }

        $oldPath = $student->photo_path;
        $newPath = 'student-photos/'.Str::random(40).'.'.$ext;
        Storage::disk('private')->put($newPath, file_get_contents($file->getRealPath()));

        $student->update(['photo_path' => $newPath]);

        if ($oldPath && Storage::disk('private')->exists($oldPath)) {
            Storage::disk('private')->delete($oldPath);
        }

        AuditService::log($request->user(), 'student.photo_changed', Student::class, $student->id, null, null);

        return back()->with('status', 'Photo updated.');
    }

    public function destroy(Request $request, Student $student): RedirectResponse
    {
        $this->authorize('updatePhoto', $student);

        $path = $student->photo_path;

        if (! $path) {
            return back();
        }

        $student->update(['photo_path' => null]);

        if (Storage::disk('private')->exists($path)) {
            Storage::disk('private')->delete($path);
        }

        AuditService::log($request->user(), 'student.photo_changed', Student::class, $student->id, null, null);

        return back()->with('status', 'Photo removed.');
    }
}
