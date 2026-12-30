<?php

use App\Models\User;
use App\Modules\Core\Models\SavedView;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function viewsUser(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->givePermissionTo('students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

test('a person saves the current students filters under a name', function () {
    $user = viewsUser();

    $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'students',
        'name' => 'Year 3 active',
        'filters' => ['status' => 'active', 'class_id' => '4'],
    ])->assertRedirect();

    $view = SavedView::where('user_id', $user->id)->firstOrFail();
    expect($view->name)->toBe('Year 3 active')
        ->and($view->page)->toBe('students')
        ->and($view->filters)->toBe(['status' => 'active', 'class_id' => '4']);
});

test('only the lists own filter keys are kept, and empty or oversized values are dropped', function () {
    $user = viewsUser();

    $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'students',
        'name' => 'Messy',
        'filters' => ['status' => 'left', 'search' => '  ', 'role' => 'admin', 'sql' => '1; drop table users', 'sort' => str_repeat('x', 101)],
    ])->assertRedirect();

    expect(SavedView::firstOrFail()->filters)->toBe(['status' => 'left']);
});

test('an unknown list is refused', function () {
    $this->actingAs(viewsUser())->post(route('saved-views.store'), [
        'page' => 'payroll', 'name' => 'x', 'filters' => ['status' => 'active'],
    ])->assertForbidden();

    expect(SavedView::count())->toBe(0);
});

test('someone who may not open the students list cannot save a view on it', function () {
    $user = User::factory()->create(['is_active' => true]);

    $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'students', 'name' => 'x', 'filters' => ['status' => 'active'],
    ])->assertForbidden();
});

test('a name is required, at most 60 characters and unique for that person and list', function () {
    $user = viewsUser();
    SavedView::factory()->create(['user_id' => $user->id, 'name' => 'Mine']);

    $post = fn (string $name) => $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'students', 'name' => $name, 'filters' => ['status' => 'active'],
    ]);

    $post('')->assertSessionHasErrors('name');
    $post(str_repeat('a', 61))->assertSessionHasErrors('name');
    $post('Mine')->assertSessionHasErrors('name');

    // Another person may use the same name.
    $other = viewsUser();
    $this->actingAs($other)->post(route('saved-views.store'), [
        'page' => 'students', 'name' => 'Mine', 'filters' => ['status' => 'active'],
    ])->assertSessionHasNoErrors();
});

test('a person keeps at most ten views per list', function () {
    $user = viewsUser();
    SavedView::factory()->count(10)->create(['user_id' => $user->id]);

    $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'students', 'name' => 'Eleventh', 'filters' => ['status' => 'active'],
    ])->assertSessionHasErrors('name');

    expect(SavedView::where('user_id', $user->id)->count())->toBe(10);
});

test('the students list shows only the viewers own views', function () {
    $user = viewsUser();
    $mine = SavedView::factory()->create(['user_id' => $user->id, 'name' => 'Mine']);
    SavedView::factory()->create(['name' => 'Someone elses']);

    $this->actingAs($user)->get(route('students.index'))
        ->assertInertia(fn ($page) => $page
            ->has('savedViews', 1)
            ->where('savedViews.0.id', $mine->id)
            ->where('savedViews.0.name', 'Mine'));
});

test('a person deletes their own view but not someone elses', function () {
    $user = viewsUser();
    $mine = SavedView::factory()->create(['user_id' => $user->id]);
    $theirs = SavedView::factory()->create();

    $this->actingAs($user)->delete(route('saved-views.destroy', $theirs))->assertForbidden();
    expect(SavedView::whereKey($theirs->id)->exists())->toBeTrue();

    $this->actingAs($user)->delete(route('saved-views.destroy', $mine))->assertRedirect();
    expect(SavedView::whereKey($mine->id)->exists())->toBeFalse();
});

test('a guest cannot save or delete views', function () {
    $view = SavedView::factory()->create();

    $this->post(route('saved-views.store'), ['page' => 'students', 'name' => 'x', 'filters' => []])->assertRedirect(route('login'));
    $this->delete(route('saved-views.destroy', $view))->assertRedirect(route('login'));
});

function viewsStaffUser(string ...$permissions): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->givePermissionTo($permissions);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

test('a person saves staff and classes views with only each lists own filter keys', function () {
    $user = viewsStaffUser('staff.view', 'classes.view');

    $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'staff', 'name' => 'Active teachers',
        'filters' => ['role' => 'subject_teacher', 'active' => '1', 'class_id' => '4', 'status' => 'active'],
    ])->assertRedirect();
    $this->actingAs($user)->post(route('saved-views.store'), [
        'page' => 'classes', 'name' => 'Inactive in section',
        'filters' => ['status' => 'inactive', 'section_id' => '2', 'role' => 'admin', 'active' => '0'],
    ])->assertRedirect();

    expect(SavedView::where('page', 'staff')->firstOrFail()->filters)->toBe(['role' => 'subject_teacher', 'active' => '1'])
        ->and(SavedView::where('page', 'classes')->firstOrFail()->filters)->toBe(['status' => 'inactive', 'section_id' => '2']);
});

test('the staff and classes lists show only the viewers own views for that list', function () {
    $user = viewsStaffUser('staff.view', 'classes.view');
    $staffView = SavedView::factory()->create(['user_id' => $user->id, 'page' => 'staff', 'name' => 'Mine staff']);
    SavedView::factory()->create(['user_id' => $user->id, 'page' => 'classes', 'name' => 'Mine classes']);
    SavedView::factory()->create(['page' => 'staff', 'name' => 'Someone elses']);

    $this->actingAs($user)->get(route('staff.index'))
        ->assertInertia(fn ($page) => $page->has('savedViews', 1)->where('savedViews.0.id', $staffView->id));
    $this->actingAs($user)->get(route('classes.index'))
        ->assertInertia(fn ($page) => $page->has('savedViews', 1)->where('savedViews.0.name', 'Mine classes'));
});

test('someone who may not open the staff or classes list cannot save a view on it', function () {
    $user = User::factory()->create(['is_active' => true]);

    foreach (['staff', 'classes'] as $page) {
        $this->actingAs($user)->post(route('saved-views.store'), [
            'page' => $page, 'name' => 'x', 'filters' => ['status' => 'active'],
        ])->assertForbidden();
    }

    expect(SavedView::count())->toBe(0);
});
