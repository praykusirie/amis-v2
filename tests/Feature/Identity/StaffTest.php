<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Actions\CreateStaffAction;
use App\Modules\Identity\Actions\DeactivateUserAction;
use App\Modules\Identity\Actions\ReactivateUserAction;
use App\Modules\Identity\Actions\ResetTwoFactorAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Identity\Notifications\StaffEmailChangedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function superAdmin(): User
    {
        return User::factory()->withConfirmedTwoFactor()->create()->assignRole('super_admin');
    }

    private function admin(): User
    {
        return User::factory()->withConfirmedTwoFactor()->create()->assignRole('admin');
    }

    private function teacher(): User
    {
        return User::factory()->create()->assignRole('subject_teacher');
    }

    // ── R1: is_active — inactive user blocked at login ────────────────────────

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'blocked@example.com', 'password' => bcrypt('Password1')]);

        $response = $this->post('/login', [
            'email' => 'blocked@example.com',
            'password' => 'Password1',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_active_user_can_log_in(): void
    {
        $user = User::factory()->create(['email' => 'active@example.com', 'password' => bcrypt('Password1')]);

        $response = $this->post('/login', [
            'email' => 'active@example.com',
            'password' => 'Password1',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_mid_session_is_redirected_to_login(): void
    {
        $user = User::factory()->create();

        // Deactivate after session starts.
        $user->forceFill(['is_active' => false])->save();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertRedirect(route('login'));
    }

    // ── R2: staff_profiles table ───────────────────────────────────────────────

    public function test_staff_profile_can_be_created_with_all_r2_fields(): void
    {
        $user = User::factory()->create();

        $profile = StaffProfile::create([
            'user_id' => $user->id,
            'staff_number' => 'T-001',
            'phone' => '+255700000001',
            'job_title' => 'Class Teacher',
            'department' => 'Primary',
            'employment_type' => 'full_time',
            'date_joined' => '2023-09-01',
            'emergency_contact_name' => 'Jane Doe',
            'emergency_contact_phone' => '+255700000002',
        ]);

        $this->assertDatabaseHas('staff_profiles', [
            'user_id' => $user->id,
            'staff_number' => 'T-001',
            'employment_type' => 'full_time',
        ]);
    }

    public function test_staff_profile_nullable_fields_are_nullable(): void
    {
        $user = User::factory()->create();

        $profile = StaffProfile::create(['user_id' => $user->id]);

        $this->assertNull($profile->staff_number);
        $this->assertNull($profile->phone);
        $this->assertNull($profile->job_title);
    }

    public function test_staff_profile_belongs_to_user(): void
    {
        $user = User::factory()->create();
        StaffProfile::create(['user_id' => $user->id]);

        $this->assertTrue($user->staffProfile->is($user->fresh()->staffProfile));
    }

    // ── R3: Photos in private storage ─────────────────────────────────────────

    public function test_photo_upload_rejects_non_image_mime(): void
    {
        Storage::fake('private');

        $admin = $this->admin();
        $teacher = $this->teacher();

        $file = UploadedFile::fake()->create('document.jpg', 1, 'application/pdf');

        $response = $this->actingAs($admin)
            ->post(route('staff.photo.update', $teacher), ['photo' => $file]);

        $response->assertSessionHasErrors('photo');
        $this->assertCount(0, Storage::disk('private')->allFiles());
    }

    public function test_photo_upload_rejects_oversized_file(): void
    {
        Storage::fake('private');

        $admin = $this->admin();
        $teacher = $this->teacher();

        // 3 MB > 2 MB limit
        $file = UploadedFile::fake()->create('photo.jpg', 3072, 'image/jpeg');

        $response = $this->actingAs($admin)
            ->post(route('staff.photo.update', $teacher), ['photo' => $file]);

        $response->assertSessionHasErrors('photo');
    }

    public function test_photo_is_stored_in_private_disk(): void
    {
        Storage::fake('private');
        Notification::fake();

        $admin = $this->admin();
        $teacher = $this->teacher();

        $file = UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg');

        $this->actingAs($admin)
            ->post(route('staff.photo.update', $teacher), ['photo' => $file]);

        $teacher->refresh();
        $this->assertNotNull($teacher->staffProfile?->photo_path);
        Storage::disk('private')->assertExists($teacher->staffProfile->photo_path);
    }

    public function test_old_photo_deleted_on_replace(): void
    {
        Storage::fake('private');
        Notification::fake();

        $admin = $this->admin();
        $teacher = $this->teacher();

        // Upload first photo.
        $file1 = UploadedFile::fake()->create('photo1.jpg', 100, 'image/jpeg');
        $this->actingAs($admin)
            ->post(route('staff.photo.update', $teacher), ['photo' => $file1]);

        $firstPath = $teacher->fresh()->staffProfile->photo_path;
        Storage::disk('private')->assertExists($firstPath);

        // Upload replacement.
        $file2 = UploadedFile::fake()->create('photo2.jpg', 100, 'image/jpeg');
        $this->actingAs($admin)
            ->post(route('staff.photo.update', $teacher), ['photo' => $file2]);

        Storage::disk('private')->assertMissing($firstPath);
    }

    // ── R4: Admin creates staff, set-password email ───────────────────────────

    public function test_admin_can_create_staff_and_set_password_notification_is_sent(): void
    {
        Notification::fake();
        Storage::fake('private');

        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('staff.store'), [
            'name' => 'Test Teacher',
            'email' => 'teacher@test.com',
            'role' => 'subject_teacher',
            'employment_type' => 'full_time',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'teacher@test.com']);

        $newUser = User::where('email', 'teacher@test.com')->first();
        Notification::assertSentTo($newUser, ResetPassword::class);
    }

    public function test_staff_creation_still_requires_an_email(): void
    {
        $this->actingAs($this->admin())->post(route('staff.store'), [
            'name' => 'No Email Teacher',
            'role' => 'subject_teacher',
            'employment_type' => 'full_time',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['name' => 'No Email Teacher']);
    }

    public function test_resend_set_password_sends_notification(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $teacher = $this->teacher();

        $response = $this->actingAs($admin)
            ->post(route('staff.resend-set-password', $teacher));

        $response->assertSessionHasNoErrors();
        Notification::assertSentTo($teacher, ResetPassword::class);
    }

    // ── R5: Password rules ────────────────────────────────────────────────────

    public function test_password_too_short_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('Password1')]);

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'Password1',
            'password' => 'Ab1Cd2E',   // 7 chars < min 8
            'password_confirmation' => 'Ab1Cd2E',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_password_too_long_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('Password1')]);
        $long = str_repeat('Aa1', 22); // 66 chars > max 64

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'Password1',
            'password' => $long,
            'password_confirmation' => $long,
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_password_without_uppercase_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('Password1')]);

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'Password1',
            'password' => 'alllower1',
            'password_confirmation' => 'alllower1',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_password_without_number_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('Password1')]);

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'Password1',
            'password' => 'NoNumbers!!',
            'password_confirmation' => 'NoNumbers!!',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_valid_password_min8_is_accepted(): void
    {
        $user = User::factory()->create(['password' => bcrypt('Password1')]);

        $response = $this->actingAs($user)->put('/settings/password', [
            'current_password' => 'Password1',
            'password' => 'NewPass1',
            'password_confirmation' => 'NewPass1',
        ]);

        $response->assertSessionHasNoErrors();
    }

    // ── R6: Deactivate / Reactivate ───────────────────────────────────────────

    public function test_user_cannot_deactivate_themselves(): void
    {
        $admin = $this->admin();

        $this->expectException(AuthorizationException::class);

        (new DeactivateUserAction)->execute($admin, $admin);
    }

    public function test_admin_cannot_deactivate_super_admin(): void
    {
        $admin = $this->admin();
        $super = $this->superAdmin();

        $this->expectException(AuthorizationException::class);

        (new DeactivateUserAction)->execute($admin, $super);
    }

    public function test_deactivating_last_super_admin_throws(): void
    {
        // Start with exactly one super_admin.
        $actor = $this->superAdmin();
        $helper = User::factory()->withConfirmedTwoFactor()->create()->assignRole('super_admin');

        // Deactivate helper, leaving only actor.
        (new DeactivateUserAction)->execute($actor, $helper);

        // Another actor tries to deactivate the last active super_admin.
        $actor2 = User::factory()->withConfirmedTwoFactor()->create()->assignRole('super_admin');
        // Deactivated in the database after their account was loaded (another request got there first).
        User::whereKey($actor2->id)->update(['is_active' => false]);

        $this->expectException(\InvalidArgumentException::class);

        (new DeactivateUserAction)->execute($actor2, $actor);
    }

    public function test_super_admin_can_deactivate_admin_and_reactivate(): void
    {
        $superAdmin = $this->superAdmin();
        $admin = $this->admin();

        (new DeactivateUserAction)->execute($superAdmin, $admin);
        $admin->refresh();
        $this->assertFalse($admin->is_active);

        (new ReactivateUserAction)->execute($superAdmin, $admin);
        $admin->refresh();
        $this->assertTrue($admin->is_active);
    }

    public function test_deactivate_produces_audit_event(): void
    {
        $superAdmin = $this->superAdmin();
        $admin = $this->admin();

        (new DeactivateUserAction)->execute($superAdmin, $admin);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'staff.deactivated',
            'entity_id' => (string) $admin->id,
        ]);
    }

    public function test_reactivate_produces_audit_event(): void
    {
        $superAdmin = $this->superAdmin();
        $admin = User::factory()->inactive()->create()->assignRole('admin');

        (new ReactivateUserAction)->execute($superAdmin, $admin);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'staff.reactivated',
            'entity_id' => (string) $admin->id,
        ]);
    }

    // ── R7: Self-service profile editing ──────────────────────────────────────

    public function test_user_can_update_own_name(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'New Name',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_email_field_is_ignored_in_self_service_profile_update(): void
    {
        $user = User::factory()->create([
            'email' => 'original@example.com',
            'name' => 'Original Name',
        ]);

        $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'New Name',
            'email' => 'hacker@example.com',
        ]);

        $this->assertSame('original@example.com', $user->fresh()->email);
    }

    public function test_admin_can_update_staff_email_via_staff_edit(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();

        $response = $this->actingAs($admin)
            ->patch(route('staff.update', $teacher), [
                'name' => $teacher->name,
                'email' => 'new-email@example.com',
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('new-email@example.com', $teacher->fresh()->email);
    }

    public function test_email_change_via_staff_edit_is_audited(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();
        $oldEmail = $teacher->email;

        $this->actingAs($admin)->patch(route('staff.update', $teacher), [
            'name' => $teacher->name,
            'email' => 'audited@example.com',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'staff.updated',
            'entity_id' => (string) $teacher->id,
        ]);
    }

    // ── R8: 2FA mandatory for admin / super_admin ──────────────────────────────

    public function test_admin_without_2fa_is_redirected_to_2fa_setup(): void
    {
        // Create admin WITHOUT confirmed 2FA.
        $admin = User::factory()->create()->assignRole('admin');

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertRedirect(route('two-factor.index'));
    }

    public function test_super_admin_without_2fa_is_redirected_to_2fa_setup(): void
    {
        $superAdmin = User::factory()->create()->assignRole('super_admin');

        $response = $this->actingAs($superAdmin)->get('/dashboard');

        $response->assertRedirect(route('two-factor.index'));
    }

    public function test_admin_with_confirmed_2fa_can_access_dashboard(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk();
    }

    public function test_admin_cannot_disable_own_2fa(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/settings/two-factor');

        $response->assertForbidden();
    }

    public function test_super_admin_cannot_disable_own_2fa(): void
    {
        $superAdmin = $this->superAdmin();

        $response = $this->actingAs($superAdmin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/settings/two-factor');

        $response->assertForbidden();
    }

    public function test_two_factor_show_returns_can_disable_false_for_admin(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/settings/two-factor');

        $response->assertInertia(fn ($page) => $page->where('canDisable', false));
    }

    // ── R9: Only super_admin resets others' 2FA ────────────────────────────────

    public function test_super_admin_can_reset_another_users_2fa(): void
    {
        $superAdmin = $this->superAdmin();
        $teacher = $this->teacher();
        app(EnableTwoFactorAuthentication::class)($teacher);
        $teacher->forceFill(['two_factor_confirmed_at' => now()])->save();

        (new ResetTwoFactorAction)->execute($superAdmin, $teacher);

        $teacher->refresh();
        $this->assertNull($teacher->two_factor_secret);
        $this->assertNull($teacher->two_factor_confirmed_at);
    }

    public function test_admin_cannot_reset_2fa(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();

        $this->expectException(AuthorizationException::class);

        (new ResetTwoFactorAction)->execute($admin, $teacher);
    }

    public function test_reset_2fa_produces_audit_event(): void
    {
        $superAdmin = $this->superAdmin();
        $teacher = $this->teacher();
        app(EnableTwoFactorAuthentication::class)($teacher);
        $teacher->forceFill(['two_factor_confirmed_at' => now()])->save();

        (new ResetTwoFactorAction)->execute($superAdmin, $teacher);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'staff.two_factor_reset',
            'entity_id' => (string) $teacher->id,
        ]);
    }

    // ── R10: staff.view and staff.manage permissions ───────────────────────────

    public function test_staff_view_and_manage_permissions_exist_in_seeder(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'staff.view']);
        $this->assertDatabaseHas('permissions', ['name' => 'staff.manage']);
    }

    public function test_super_admin_has_staff_view_and_manage_permissions(): void
    {
        $superAdmin = $this->superAdmin();

        $this->assertTrue($superAdmin->can('staff.view'));
        $this->assertTrue($superAdmin->can('staff.manage'));
    }

    public function test_admin_has_staff_view_and_manage_permissions(): void
    {
        $admin = $this->admin();

        $this->assertTrue($admin->can('staff.view'));
        $this->assertTrue($admin->can('staff.manage'));
    }

    public function test_subject_teacher_does_not_have_staff_view_or_manage(): void
    {
        $teacher = $this->teacher();

        $this->assertFalse($teacher->can('staff.view'));
        $this->assertFalse($teacher->can('staff.manage'));
    }

    // ── R11: Audit events ─────────────────────────────────────────────────────

    public function test_creating_staff_produces_audit_event(): void
    {
        Notification::fake();

        $admin = $this->admin();

        (new CreateStaffAction)->execute(
            $admin,
            ['name' => 'Audited Teacher', 'email' => 'audit-teacher@test.com'],
            ['employment_type' => 'full_time'],
            'subject_teacher',
        );

        $this->assertDatabaseHas('audit_events', [
            'action' => 'staff.created',
        ]);
    }

    // ── R12: Inertia pages render for authorized users ─────────────────────────

    public function test_staff_index_renders_for_admin(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('staff.index'));

        $response->assertOk()->assertInertia(fn ($page) => $page->component('staff/index'));
    }

    public function test_staff_index_counts_active_and_inactive_whatever_the_status_filter(): void
    {
        $admin = $this->admin();
        $before = User::query()->withoutRole('super_admin')->where('is_active', true)->count();
        User::factory()->count(2)->create(['is_active' => true]);
        User::factory()->create(['is_active' => false]);

        $this->actingAs($admin)->get(route('staff.index', ['active' => '0']))
            ->assertInertia(fn ($page) => $page
                ->where('counts.active', $before + 2)
                ->where('counts.inactive', 1)
                ->where('counts.all', $before + 3));
    }

    public function test_staff_create_renders_for_admin(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('staff.create'));

        $response->assertOk()->assertInertia(fn ($page) => $page->component('staff/create'));
    }

    public function test_staff_show_renders_for_admin(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();

        $response = $this->actingAs($admin)->get(route('staff.show', $teacher));

        $response->assertOk()->assertInertia(fn ($page) => $page->component('staff/show'));
    }

    public function test_staff_edit_renders_for_admin(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();

        $response = $this->actingAs($admin)->get(route('staff.edit', $teacher));

        $response->assertOk()->assertInertia(fn ($page) => $page->component('staff/edit'));
    }

    public function test_guest_is_redirected_from_staff_index(): void
    {
        $response = $this->get(route('staff.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_subject_teacher_cannot_access_staff_index(): void
    {
        $teacher = $this->teacher();

        $response = $this->actingAs($teacher)->get(route('staff.index'));

        $response->assertForbidden();
    }

    // ── R13: profile.destroy removed ──────────────────────────────────────────

    public function test_delete_settings_profile_route_does_not_exist(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->delete('/settings/profile', [
            'password' => 'password',
        ]);

        // Route was removed; expect 404 or 405.
        $this->assertContains($response->status(), [404, 405]);
    }

    // ── R7 (self-service phone) ───────────────────────────────────────────────

    public function test_user_can_update_own_phone(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->patch('/settings/profile', [
            'name' => $admin->name,
            'phone' => '+255700000099',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('+255700000099', $admin->fresh()->staffProfile->phone);
    }

    public function test_phone_update_creates_profile_if_missing(): void
    {
        $admin = $this->admin();
        $this->assertNull($admin->staffProfile);

        $this->actingAs($admin)->patch('/settings/profile', [
            'name' => $admin->name,
            'phone' => '+255700000098',
        ]);

        $this->assertDatabaseHas('staff_profiles', ['user_id' => $admin->id, 'phone' => '+255700000098']);
    }

    public function test_parent_cannot_update_phone_and_no_profile_created(): void
    {
        $parent = User::factory()->create()->assignRole('parent');

        $response = $this->actingAs($parent)->patch('/settings/profile', [
            'name' => $parent->name,
            'phone' => '+255700000097',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('staff_profiles', ['user_id' => $parent->id]);
    }

    public function test_profile_page_passes_is_staff_false_for_parent(): void
    {
        $parent = User::factory()->create()->assignRole('parent');

        $response = $this->actingAs($parent)->get('/settings/profile');

        $response->assertInertia(fn ($page) => $page->where('isStaff', false));
    }

    // ── R7 (self-service photo on settings) ──────────────────────────────────

    public function test_self_service_photo_upload(): void
    {
        Storage::fake('private');
        $admin = $this->admin();

        $file = UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg');

        $response = $this->actingAs($admin)
            ->post('/settings/profile/photo', ['photo' => $file]);

        $response->assertSessionHasNoErrors();
        $admin->refresh();
        $this->assertNotNull($admin->staffProfile?->photo_path);
        Storage::disk('private')->assertExists($admin->staffProfile->photo_path);
        $this->assertDatabaseHas('audit_events', ['action' => 'staff.photo_changed', 'entity_id' => (string) $admin->id]);
    }

    public function test_self_service_photo_delete(): void
    {
        Storage::fake('private');
        $admin = $this->admin();
        $path = 'staff-photos/selfphoto.jpg';
        Storage::disk('private')->put($path, 'fake');
        StaffProfile::create(['user_id' => $admin->id, 'photo_path' => $path]);

        $response = $this->actingAs($admin)->delete('/settings/profile/photo');

        $response->assertSessionHasNoErrors();
        Storage::disk('private')->assertMissing($path);
        $this->assertNull($admin->fresh()->staffProfile?->photo_path);
    }

    // ── (b) Email change guards ───────────────────────────────────────────────

    public function test_email_change_requires_staff_manage_permission(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();

        // Revoke staff.manage from admin.
        (new RevokePermissionAction)->execute($this->superAdmin(), $admin, 'staff.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $response = $this->actingAs($admin)
            ->patch(route('staff.update', $teacher), [
                'name' => $teacher->name,
                'email' => 'newemail@example.com',
            ]);

        $response->assertForbidden();
        $this->assertSame($teacher->email, $teacher->fresh()->email);
    }

    public function test_old_email_notified_on_email_change(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $teacher = $this->teacher();
        $oldEmail = $teacher->email;

        $this->actingAs($admin)->patch(route('staff.update', $teacher), [
            'name' => $teacher->name,
            'email' => 'changed@example.com',
        ]);

        Notification::assertSentOnDemand(
            StaffEmailChangedNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === $oldEmail
        );
    }

    public function test_no_notification_when_email_unchanged(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $teacher = $this->teacher();

        $this->actingAs($admin)->patch(route('staff.update', $teacher), [
            'name' => $teacher->name,
            'email' => $teacher->email,
        ]);

        Notification::assertNothingSent();
    }

    public function test_email_changed_notification_contains_no_token(): void
    {
        $notification = new StaffEmailChangedNotification('Jane Doe', 'new@example.com');
        $mail = $notification->toMail(new \stdClass);

        $body = implode(' ', array_map(fn ($line) => is_string($line) ? $line : '', $mail->introLines));
        $this->assertStringNotContainsString('token', strtolower($body));
        $this->assertStringNotContainsString('reset', strtolower($body));
    }

    public function test_email_changed_notification_is_queued(): void
    {
        $this->assertInstanceOf(
            ShouldQueue::class,
            new StaffEmailChangedNotification('Jane', 'x@example.com')
        );
    }

    // ── (d) Revoked staff.manage blocks deactivation ──────────────────────────

    public function test_admin_with_revoked_staff_manage_cannot_deactivate(): void
    {
        $superAdmin = $this->superAdmin();
        $admin = $this->admin();
        $teacher = $this->teacher();

        (new RevokePermissionAction)->execute($superAdmin, $admin, 'staff.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->expectException(AuthorizationException::class);

        (new DeactivateUserAction)->execute($admin, $teacher);
    }

    public function test_admin_with_revoked_staff_manage_gets_403_on_deactivate_route(): void
    {
        $superAdmin = $this->superAdmin();
        $admin = $this->admin();
        $teacher = $this->teacher();

        (new RevokePermissionAction)->execute($superAdmin, $admin, 'staff.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $response = $this->actingAs($admin)
            ->patch(route('staff.deactivate', $teacher));

        $response->assertForbidden();
        $this->assertTrue($teacher->fresh()->is_active);
    }

    // ── Real-disk: proves config/filesystems.php has a 'private' disk defined ─

    public function test_real_disk_staff_photo_upload_and_view(): void
    {
        $tmpRoot = sys_get_temp_dir().'/amis_test_private_'.uniqid();
        mkdir($tmpRoot, 0777, true);
        config(['filesystems.disks.private.root' => $tmpRoot]);
        Storage::forgetDisk('private');

        try {
            $admin = $this->admin();
            $teacher = $this->teacher();
            $file = UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg');

            $this->actingAs($admin)
                ->post(route('staff.photo.update', $teacher), ['photo' => $file])
                ->assertSessionHasNoErrors();

            $teacher->refresh();
            $photoPath = $teacher->staffProfile?->photo_path;
            $this->assertNotNull($photoPath);
            $this->assertTrue(Storage::disk('private')->exists($photoPath));

            $this->actingAs($admin)
                ->get(route('staff.photo', $teacher))
                ->assertOk();
        } finally {
            Storage::forgetDisk('private');
            array_map('unlink', glob("{$tmpRoot}/staff-photos/*") ?: []);
            @rmdir("{$tmpRoot}/staff-photos");
            @rmdir($tmpRoot);
        }
    }
}
