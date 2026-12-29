<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Setting;
use App\Modules\Reporting\Support\ReportSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SchoolProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create();
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** @return array<string, string> */
    private function body(array $over = []): array
    {
        return $over + [
            'name' => 'Arusha Meru International School',
            'motto' => 'Truth Above All',
            'phone' => '+255 700 000 000',
            'email' => 'office@example.test',
            'address' => 'P.O. Box 1, Arusha, Tanzania',
            'website' => 'https://school.example.test',
        ];
    }

    public function test_a_non_admin_viewer_is_refused_the_profile_and_an_admin_sees_it(): void
    {
        $viewer = $this->userWith('sections.view');
        Setting::create(['key' => 'school.phone', 'value' => '+255 111']);

        $this->actingAs($viewer)->get(route('school-setup.profile'))->assertForbidden();

        $admin = $this->userWith('sections.view');
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($admin)->get(route('school-setup.profile'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('core/school-setup/profile')
                ->where('profile.phone', '+255 111'));
    }

    public function test_someone_without_section_access_cannot_open_the_profile(): void
    {
        $this->actingAs($this->userWith())->get(route('school-setup.profile'))->assertForbidden();
    }

    public function test_an_editor_saves_the_profile_and_the_report_card_name_follows(): void
    {
        $editor = $this->userWith('sections.view', 'reports.templates.manage');

        $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body(['name' => 'New School Name', 'motto' => 'New motto']))
            ->assertRedirect(route('school-setup.profile'));

        $this->assertSame('New School Name', ReportSettings::get('reports.school_name'));
        $this->assertSame('New motto', ReportSettings::get('reports.school_motto'));
        $this->assertSame('office@example.test', Setting::where('key', 'school.email')->value('value'));
        $this->assertSame(1, Setting::where('key', 'reports.school_name')->count());
    }

    public function test_a_viewer_cannot_save(): void
    {
        $viewer = $this->userWith('sections.view');

        $this->actingAs($viewer)->put(route('school-setup.profile.update'), $this->body())->assertForbidden();
        $this->assertNull(Setting::where('key', 'school.phone')->first());
    }

    public function test_the_audit_row_names_the_keys_and_never_the_values(): void
    {
        $editor = $this->userWith('sections.view', 'reports.templates.manage');

        $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body(['phone' => '+255 999 888 777']))->assertRedirect();

        $log = AuditEvent::query()->where('action', 'school_profile.saved')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('school.phone', json_encode($log->getAttributes()));
        $this->assertStringNotContainsString('999 888', json_encode($log->getAttributes()));
    }

    public function test_an_unchanged_save_writes_no_audit_row(): void
    {
        $editor = $this->userWith('sections.view', 'reports.templates.manage');
        $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body())->assertRedirect();
        $before = AuditEvent::query()->where('action', 'school_profile.saved')->count();

        $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body())->assertRedirect();

        $this->assertSame($before, AuditEvent::query()->where('action', 'school_profile.saved')->count());
    }

    public function test_bad_values_are_refused(): void
    {
        $editor = $this->userWith('sections.view', 'reports.templates.manage');
        $put = fn (array $over) => $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body($over));

        $put(['name' => ''])->assertSessionHasErrors('name');
        $put(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $put(['website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
        $put(['phone' => 'call me <b>'])->assertSessionHasErrors('phone');
        $put(['address' => str_repeat('x', 256)])->assertSessionHasErrors('address');
    }

    public function test_optional_contact_fields_can_be_cleared(): void
    {
        $editor = $this->userWith('sections.view', 'reports.templates.manage');
        $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body())->assertRedirect();

        $this->actingAs($editor)->put(route('school-setup.profile.update'), $this->body(['phone' => '', 'website' => '', 'address' => '', 'email' => '']))->assertRedirect();

        $this->assertSame('', (string) Setting::where('key', 'school.phone')->value('value'));
        $this->assertSame('', (string) Setting::where('key', 'school.website')->value('value'));
    }
}
