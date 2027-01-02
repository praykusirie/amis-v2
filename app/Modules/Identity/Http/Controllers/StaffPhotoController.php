<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\StaffProfile;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StaffPhotoController extends Controller
{
    use AuthorizesRequests;

    private const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const MAX_SIZE_KB = 2048; // 2 MB

    /** The staff member's profile, or an unsaved one so the Policy can run before anything is created. */
    private function profileFor(User $staff): StaffProfile
    {
        return $staff->staffProfile ?? (new StaffProfile)->forceFill(['user_id' => $staff->id])->setRelation('user', $staff);
    }

    /**
     * A section leader may see the photo of staff they can open in the limited staff view (the same people, so the avatar on
     * that page loads); changing or removing a photo stays with staff.manage.
     */
    public function show(Request $request, User $staff): Response
    {
        $profile = $this->profileFor($staff);

        if (! $request->user()->can('view', $profile)) {
            $this->authorize('viewLimited', $staff);
        }

        if (! $profile->exists) {
            abort(404);
        }

        $path = $profile->photo_path;

        if (! $path || ! Storage::disk('private')->exists($path)) {
            abort(404);
        }

        $contents = Storage::disk('private')->get($path);

        return response($contents, 200, [
            'Content-Type' => Storage::disk('private')->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $profile = $this->profileFor($staff);
        $this->authorize('updatePhoto', $profile);

        $request->validate([
            'photo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_SIZE_KB,
            ],
        ]);

        $file = $request->file('photo');

        // Double-check the real MIME against the allowed list.
        if (! in_array($file->getMimeType(), self::ALLOWED_MIMES, true)) {
            return back()->withErrors(['photo' => 'The file must be a JPG, PNG, or WebP image.']);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return back()->withErrors(['photo' => 'The file extension is not allowed.']);
        }

        $oldPath = $profile->photo_path;

        // Store under random filename to prevent enumeration.
        $newPath = 'staff-photos/'.Str::random(40).'.'.$ext;
        Storage::disk('private')->put($newPath, file_get_contents($file->getRealPath()));

        $profile->photo_path = $newPath;
        $profile->save();

        // Delete old photo after successful save.
        if ($oldPath && Storage::disk('private')->exists($oldPath)) {
            Storage::disk('private')->delete($oldPath);
        }

        AuditService::log(
            $request->user(),
            'staff.photo_changed',
            User::class,
            $staff->id,
            null,
            null,
        );

        return back()->with('status', 'Photo updated.');
    }

    public function destroy(Request $request, User $staff): RedirectResponse
    {
        $profile = $this->profileFor($staff);
        $this->authorize('updatePhoto', $profile);

        if (! $profile->photo_path) {
            return back();
        }

        $path = $profile->photo_path;
        $profile->update(['photo_path' => null]);

        if (Storage::disk('private')->exists($path)) {
            Storage::disk('private')->delete($path);
        }

        AuditService::log(
            $request->user(),
            'staff.photo_changed',
            User::class,
            $staff->id,
            null,
            null,
        );

        return back()->with('status', 'Photo removed.');
    }
}
