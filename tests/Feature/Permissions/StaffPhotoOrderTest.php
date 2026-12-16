<?php

use App\Models\User;
use App\Modules\Identity\Models\StaffProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\RoleMatrix;

// Finding F5: the staff photo routes look at the profile before they authorize, so a user with no right to staff
// photos gets 404 / a redirect / a new profile row instead of 403. Fixed in task 2.3b: authorize first, 403, create nothing.

function photoProbe(string $method): array
{
    $actor = RoleMatrix::plain('accountant'); // holds neither staff.view nor staff.manage
    $staff = User::factory()->create();       // no staff profile
    DB::beginTransaction();
    try {
        $r = test()->actingAs($actor)->{$method}(
            $method === 'post' ? route('staff.photo.update', $staff) : ($method === 'delete' ? route('staff.photo.destroy', $staff) : route('staff.photo', $staff)),
            $method === 'post' ? ['photo' => UploadedFile::fake()->create('p.png', 1, 'image/png')] : [],
        );
        $created = StaffProfile::where('user_id', $staff->id)->exists();
    } finally {
        DB::rollBack();
    }

    return [$r->getStatusCode(), $created];
}

it('F5 intended: an unauthorized user gets 403 and nothing is created, whatever the profile state', function (string $method) {
    config(['app.debug' => false]);
    [$status, $created] = photoProbe($method);
    expect($status)->toBe(403)->and($created)->toBeFalse();
})->with(['get', 'post', 'delete']);
