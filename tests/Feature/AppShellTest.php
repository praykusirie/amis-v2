<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ── Task 1: Blade / font ─────────────────────────────────────────────────

    public function test_blade_has_no_bunny_or_google_font_links(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringNotContainsString('fonts.bunny.net', $blade);
        $this->assertStringNotContainsString('fonts.googleapis.com', $blade);
    }

    public function test_blade_has_no_flash_script_matching_appearance_key(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringContainsString("localStorage.getItem('appearance')", $blade);
        $this->assertStringContainsString("'dark'", $blade);
        $this->assertStringContainsString("'light'", $blade);
    }

    public function test_blade_references_favicon_png(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringContainsString('favicon.png', $blade);
        $this->assertStringNotContainsString('favicon.ico', $blade);
        $this->assertStringNotContainsString('favicon.svg', $blade);
    }

    public function test_dark_primary_foreground_token_is_dark(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $darkBlock = substr($css, strpos($css, '.dark {'));
        $this->assertStringContainsString('--primary-foreground', $darkBlock);
        $this->assertStringNotContainsString('hsl(0, 0%, 98%)', $darkBlock);
    }

    // ── Task 4: Shared Inertia props ─────────────────────────────────────────

    public function test_shared_auth_user_contains_exactly_the_allowed_keys(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page
                ->has('auth.user.id')
                ->has('auth.user.name')
                ->has('auth.user.email')
                ->has('auth.user.email_verified_at')
                ->missing('auth.user.two_factor_secret')
                ->missing('auth.user.two_factor_recovery_codes')
                ->missing('auth.user.two_factor_confirmed_at')
                ->missing('auth.user.created_at')
                ->missing('auth.user.updated_at')
                ->missing('auth.user.password')
        );
    }

    public function test_shared_auth_abilities_is_empty_array(): void
    {
        // A plain user with no role and no direct permissions gets an empty list.
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page
                ->has('auth.abilities')
                ->where('auth.abilities', [])
        );
    }

    public function test_shared_auth_abilities_contains_granted_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        // Plain user with one direct permission — no 2FA redirect risk.
        $user = User::factory()->create();
        $user->givePermissionTo('students.view');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page->where(
                'auth.abilities',
                fn ($abilities) => collect($abilities)->contains('students.view')
            )
        );
    }

    public function test_shared_auth_abilities_excludes_revoked_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        // Admin requires confirmed 2FA to access any route.
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole('admin');

        // Admin has students.view by default; revoke it.
        $permission = Permission::findByName('students.view');
        UserPermissionRevoke::create([
            'user_id' => $user->id,
            'permission_id' => $permission->id,
            'revoked_by' => null,
        ]);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page->where(
                'auth.abilities',
                // abilities must be populated (staff.view present) but revoked one absent
                fn ($abilities) => collect($abilities)->contains('staff.view')
                    && ! collect($abilities)->contains('students.view')
            )
        );
    }

    // ── Task 5: Navigation routes ─────────────────────────────────────────────

    public function test_all_navigation_route_names_exist(): void
    {
        $routeNames = [
            'dashboard',
            'staff.index',
            'students.index',
            'students.leave-requests.index',
            'portal-access.index',
            'sections.index',
            'year-groups.index',
            'classes.index',
            'academic-years.index',
            'subjects.index',
            'class-staff.index',
            'teacher-assignments.index',
            'student-subjects.index',
            'imports.students.create',
            'imports.staff.create',
            'imports.teaching-load.create',
            'identity.role-permissions.index',
            'identity.roles.index',
            'assessment.marks.index',
            'assessment.cpa.index',
            'assessment.class-comments.index',
            'assessment.subject-comments.index',
            'assessment.comment-rules.index',
            'assessment.schemes.index',
            'assessment.term-schemes.index',
            'assessment.releases.index',
            'assessment.corrections.index',
            'assessment.grade-scales.index',
            'assessment.rating-scales.index',
            'attendance.dashboard.index',
            'attendance.register.index',
            'attendance.term-totals.index',
            'attendance.closures.index',
            'reports.results',
            'reports.attendance',
            'reports.branding.index',
            'reports.cards.index',
            'reports.students',
            'reports.teaching',
            'reports.exports.index',
            'parent.report-cards.index',
            'exams.index',
            'exams.review',
            'exams.print',
            'exams.worksheets.index',
            'exams.windows.index',
        ];

        foreach ($routeNames as $name) {
            $this->assertTrue(Route::has($name), "Route '$name' is missing from Laravel's route list.");
        }
    }

    public function test_import_students_nav_visible_to_user_with_students_add(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->givePermissionTo('students.add');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page->where(
                'auth.abilities',
                fn ($abilities) => collect($abilities)->contains('students.add')
            )
        );
    }

    // ── Task 6: Home redirects + registration disabled ───────────────────────

    public function test_root_redirects_guest_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_root_redirects_authenticated_user_to_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_registration_is_not_accessible(): void
    {
        $this->get('/register')->assertStatus(404);
    }

    // ── Task 7: Inertia error pages ───────────────────────────────────────────

    public function test_404_renders_inertia_error_page(): void
    {
        // assertInertia() reads viewData('page'), so no X-Inertia header — view response required.
        $response = $this->get('/this-route-does-not-exist-xyzzy');

        $response->assertStatus(404)
            ->assertInertia(fn ($page) => $page
                ->component('error')
                ->where('status', 404));
    }

    public function test_403_renders_inertia_error_page(): void
    {
        Route::get('/__test/forbidden', fn () => abort(403));

        $response = $this->get('/__test/forbidden');

        $response->assertStatus(403)
            ->assertInertia(fn ($page) => $page
                ->component('error')
                ->where('status', 403));
    }

    public function test_500_renders_inertia_error_page(): void
    {
        config(['app.debug' => false]);
        Route::get('/__test/broken', fn () => abort(500));

        $response = $this->get('/__test/broken');

        $response->assertStatus(500)
            ->assertInertia(fn ($page) => $page
                ->component('error')
                ->where('status', 500));
    }

    public function test_419_csrf_expiry_redirects_back_with_message(): void
    {
        // VerifyCsrfToken always skips in unit tests (runningUnitTests() == true),
        // so we throw TokenMismatchException directly through a test route instead.
        Route::get('/__test/token-mismatch', function () {
            throw new TokenMismatchException;
        });

        $response = $this->from(route('login'))->get('/__test/token-mismatch');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('message', 'Your session has expired. Please try again.');
    }

    // ── Nav sidebar: Nav entries ─────────────────────────────────────────────

    public function test_admin_abilities_include_staff_and_students(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole('admin');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->where('auth.abilities', fn ($a) => collect($a)->contains('staff.view'))
            ->where('auth.abilities', fn ($a) => collect($a)->contains('students.view'))
        );
    }

    public function test_parent_abilities_exclude_staff_and_students(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('parent');

        // A parent-only account is sent to the portal on purpose (7a-2).
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('portal.home'));
        $response = $this->actingAs($user)->get(route('portal.home'));

        $response->assertInertia(fn ($page) => $page
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('staff.view'))
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('students.view'))
        );
    }

    public function test_subject_teacher_abilities_exclude_staff_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('subject_teacher');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('staff.view'))
            ->where('auth.abilities', fn ($a) => collect($a)->contains('students.view'))
        );
    }

    public function test_hidden_menu_route_still_returns_403_without_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        // Parent has no staff.view — staff.index is hidden in the sidebar for them.
        $user = User::factory()->create();
        $user->assignRole('parent');

        $this->actingAs($user)->get(route('staff.index'))->assertStatus(403);
    }

    // ── Task 1.6: Teaching sidebar visibility ────────────────────────────────

    public function test_head_of_primary_abilities_include_all_four_teaching_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole('head_of_primary');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->where('auth.abilities', fn ($a) => collect($a)->contains('subjects.manage'))
            ->where('auth.abilities', fn ($a) => collect($a)->contains('homeroom.manage'))
            ->where('auth.abilities', fn ($a) => collect($a)->contains('teaching_load.manage'))
            ->where('auth.abilities', fn ($a) => collect($a)->contains('students.subjects.manage'))
        );
    }

    public function test_deputy_abilities_include_subjects_but_not_homeroom_or_teaching_load(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('deputy_lower_secondary');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->where('auth.abilities', fn ($a) => collect($a)->contains('subjects.manage'))
            ->where('auth.abilities', fn ($a) => collect($a)->contains('students.subjects.manage'))
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('homeroom.manage'))
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('teaching_load.manage'))
        );
    }

    public function test_subject_teacher_abilities_exclude_all_teaching_management_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('subject_teacher');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('subjects.manage'))
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('homeroom.manage'))
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('teaching_load.manage'))
            ->where('auth.abilities', fn ($a) => ! collect($a)->contains('students.subjects.manage'))
        );
    }
}
