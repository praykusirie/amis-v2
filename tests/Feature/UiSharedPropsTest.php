<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function uiAdmin(): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = User::factory()->create(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));

    return $user;
}

test('flash shares message, status and error as plain strings', function () {
    $this->actingAs(uiAdmin())
        ->withSession(['message' => 'Saved.', 'status' => 'done', 'error' => 'Could not save.'])
        ->get(route('staff.index'))
        ->assertInertia(fn ($p) => $p->where('flash.message', 'Saved.')->where('flash.status', 'done')->where('flash.error', 'Could not save.'));
});

test('staff list sorts by whitelisted columns and ignores others', function () {
    $admin = uiAdmin();
    User::factory()->create(['name' => 'Zed']);

    $this->actingAs($admin)->get(route('staff.index', ['sort' => 'name', 'dir' => 'desc']))
        ->assertInertia(fn ($p) => $p->where('staff.data.0.name', 'Zed')->where('filters.sort', 'name'));

    $this->get(route('staff.index', ['sort' => 'password']))->assertOk();
});
