<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\StaffProfile;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    use AuthorizesRequests;

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $isStaff = $user->roles()->where('name', '!=', 'parent')->exists();

        return Inertia::render('settings/profile', [
            'status' => $request->session()->get('status'),
            'isStaff' => $isStaff,
            'staffProfile' => $isStaff ? $user->staffProfile : null,
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $before = $user->name;

        $user->fill(['name' => $request->validated('name')])->save();

        $isStaff = $user->roles()->where('name', '!=', 'parent')->exists();

        if ($isStaff) {
            $profile = StaffProfile::firstOrCreate(['user_id' => $user->id]);
            $profile->update(['phone' => $request->validated('phone')]);
        }

        AuditService::log(
            $user,
            'profile.updated',
            User::class,
            $user->id,
            ['name' => $before],
            ['name' => $user->name],
        );

        return to_route('profile.edit');
    }
}
