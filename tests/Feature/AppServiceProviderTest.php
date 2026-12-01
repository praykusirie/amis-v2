<?php

use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;

it('enables all three strict mode guards in the testing environment', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();
    expect(Model::preventsSilentlyDiscardingAttributes())->toBeTrue();
    expect(Model::preventsAccessingMissingAttributes())->toBeTrue();
});

it('throws on lazy loading a relationship from a collection', function () {
    User::factory()->count(2)->create();
    $users = User::all();

    expect(fn () => $users->first()->notifications)
        ->toThrow(LazyLoadingViolationException::class);
});

it('throws when filling a non-fillable attribute', function () {
    expect(fn () => (new User)->fill(['non_existent' => 'value']))
        ->toThrow(MassAssignmentException::class);
});
