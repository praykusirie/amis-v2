<?php

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('web')->post('/test-csrf-route', function () {
        throw new TokenMismatchException;
    });
});

it('redirects a guest with an expired token to login with a flash message', function () {
    $response = $this->post('/test-csrf-route');

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('message', 'Your session has expired. Please try again.');
});

it('redirects a signed-in user with a bad token back with a flash message', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withHeaders(['Referer' => route('dashboard')])
        ->post('/test-csrf-route');

    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHas('message', 'Your session has expired. Please try again.');
});
