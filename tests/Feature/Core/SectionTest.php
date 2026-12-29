<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Http\Requests\StoreSectionRequest;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grantPermissions(User $user, string ...$names): void
    {
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($names);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_sections_index_route_is_registered(): void
    {
        $this->assertTrue(Route::has('sections.index'), "Route 'sections.index' is not registered.");
    }

    public function test_sections_store_route_is_registered(): void
    {
        $this->assertTrue(Route::has('sections.store'), "Route 'sections.store' is not registered.");
    }

    public function test_sections_index_route_has_web_auth_middleware(): void
    {
        $middleware = collect(Route::getRoutes()->getByName('sections.index')?->gatherMiddleware() ?? []);

        $this->assertTrue($middleware->contains('web'), "Route is missing 'web' middleware.");
        $this->assertTrue($middleware->contains('auth'), "Route is missing 'auth' middleware.");
        // F3: email verification is not enforced; RouteSweepTest asserts no route carries 'verified'.
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_to_login_on_index(): void
    {
        $this->get(route('sections.index'))->assertRedirect(route('login'));
    }

    public function test_guest_is_redirected_to_login_on_store(): void
    {
        $this->post(route('sections.store'), [])->assertRedirect(route('login'));
    }

    // ── sections.view: 403 without permission ─────────────────────────────────

    public function test_authenticated_user_without_view_permission_gets_403(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('sections.index'))->assertForbidden();
    }

    private function adminWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, ...$permissions);
        $user->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    public function test_a_non_admin_with_the_view_permission_is_refused_the_index(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view');
        $this->actingAs($user);

        $this->get(route('sections.index'))->assertForbidden();
        $this->assertFalse($user->can('viewAny', Section::class));
    }

    // ── sections.view: happy path ─────────────────────────────────────────────

    public function test_authenticated_user_with_view_permission_gets_index_page(): void
    {
        $user = $this->adminWith('sections.view');
        $this->actingAs($user);

        $this->get(route('sections.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('core/sections/index'));
    }

    // ── sections.manage: 403 without permission ───────────────────────────────

    public function test_authenticated_user_without_manage_permission_cannot_store(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('sections.store'), [
            'code' => 'primary',
            'name' => 'Primary',
            'sort_order' => 2,
        ])->assertForbidden();
    }

    // ── sections.manage: happy path ───────────────────────────────────────────

    public function test_authenticated_user_with_manage_permission_can_store_section(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view', 'sections.manage');
        $this->actingAs($user);

        $this->post(route('sections.store'), [
            'code' => 'primary',
            'name' => 'Primary',
            'sort_order' => 2,
        ])->assertRedirect(route('sections.index'));

        $this->assertDatabaseHas('sections', ['code' => 'primary', 'name' => 'Primary']);
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_duplicate_code_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        Section::factory()->create(['code' => 'primary']);

        $this->post(route('sections.store'), [
            'code' => 'primary',
            'name' => 'Primary Duplicate',
        ])->assertSessionHasErrors('code');
    }

    public function test_bad_code_format_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $this->post(route('sections.store'), [
            'code' => 'Has Spaces',
            'name' => 'Test',
        ])->assertSessionHasErrors('code');
    }

    public function test_code_over_50_chars_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $this->post(route('sections.store'), [
            'code' => str_repeat('a', 51),
            'name' => 'Test',
        ])->assertSessionHasErrors('code');
    }

    public function test_name_over_100_chars_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $this->post(route('sections.store'), [
            'code' => 'test',
            'name' => str_repeat('a', 101),
        ])->assertSessionHasErrors('name');
    }

    /**
     * TrimStrings middleware trims all string input before it reaches validation,
     * so no validated() override is needed in StoreSectionRequest.
     */
    public function test_name_with_surrounding_spaces_is_stored_trimmed(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view', 'sections.manage');
        $this->actingAs($user);

        $this->post(route('sections.store'), [
            'code' => 'primary',
            'name' => '  Primary  ',
        ])->assertRedirect(route('sections.index'));

        $this->assertDatabaseHas('sections', ['name' => 'Primary']);
    }

    /**
     * validated('code') must return a plain string — not broken by an override
     * that attempts $data['name'] on a non-array value.
     */
    public function test_validated_with_key_returns_the_code_string(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        Route::post('/__test/validated-key', function (StoreSectionRequest $request) {
            return response()->json(['result' => $request->validated('code')]);
        });

        $this->post('/__test/validated-key', [
            'code' => 'primary',
            'name' => 'Primary',
        ])
            ->assertOk()
            ->assertJsonPath('result', 'primary');
    }

    public function test_v1_codes_pass_validation(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view', 'sections.manage');
        $this->actingAs($user);

        foreach (['lower_secondary', 'igcse', 'a_level'] as $i => $code) {
            $this->post(route('sections.store'), [
                'code' => $code,
                'name' => ucfirst(str_replace('_', ' ', $code)),
                'sort_order' => $i + 3,
            ])->assertRedirect(route('sections.index'));

            $this->assertDatabaseHas('sections', ['code' => $code]);
        }
    }

    // ── Policy unit tests ─────────────────────────────────────────────────────

    public function test_policy_view_any_denied_without_sections_view_ability(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('viewAny', Section::class));
    }

    public function test_policy_view_denied_without_sections_view_ability(): void
    {
        $user = User::factory()->create();
        $section = Section::factory()->create();

        $this->assertFalse($user->can('view', $section));
    }

    public function test_policy_create_denied_without_sections_manage_ability(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('create', Section::class));
    }

    public function test_policy_view_any_granted_with_sections_view_ability(): void
    {
        $user = $this->adminWith('sections.view');

        $this->assertTrue($user->can('viewAny', Section::class));
    }

    public function test_policy_create_granted_with_sections_manage_ability(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');

        $this->assertTrue($user->can('create', Section::class));
    }

    // ── Section update ────────────────────────────────────────────────────────

    public function test_authenticated_user_with_manage_permission_can_update_section_name(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view', 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);

        $this->patch(route('sections.update', $section), ['name' => 'Primary (Updated)'])
            ->assertRedirect(route('sections.index'));

        $this->assertDatabaseHas('sections', ['id' => $section->id, 'name' => 'Primary (Updated)']);
    }

    public function test_section_code_cannot_be_changed_via_update(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);

        $this->patch(route('sections.update', $section), ['code' => 'changed', 'name' => 'Primary'])
            ->assertRedirect();

        $this->assertDatabaseHas('sections', ['id' => $section->id, 'code' => 'primary']);
    }

    public function test_update_requires_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary']);

        $this->patch(route('sections.update', $section), ['name' => 'New Name'])
            ->assertForbidden();
    }

    // ── Section delete ────────────────────────────────────────────────────────

    public function test_section_delete_refused_when_year_groups_exist(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary']);
        YearGroup::factory()->create(['section_id' => $section->id]);

        $this->delete(route('sections.destroy', $section))
            ->assertRedirect();

        $this->assertDatabaseHas('sections', ['id' => $section->id]);
    }

    public function test_section_delete_refused_when_users_are_assigned(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary']);
        $assignedUser = User::factory()->create();
        $assignedUser->sections()->attach($section->id);

        $this->delete(route('sections.destroy', $section))
            ->assertRedirect();

        $this->assertDatabaseHas('sections', ['id' => $section->id]);
    }

    public function test_section_delete_succeeds_when_no_constraints(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary']);

        $this->delete(route('sections.destroy', $section))
            ->assertRedirect(route('sections.index'));

        $this->assertDatabaseMissing('sections', ['id' => $section->id]);
    }

    public function test_delete_requires_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary']);

        $this->delete(route('sections.destroy', $section))->assertForbidden();
    }

    // ── Audit ─────────────────────────────────────────────────────────────────

    public function test_section_create_logs_audit_event(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view', 'sections.manage');
        $this->actingAs($user);

        $this->post(route('sections.store'), ['code' => 'primary', 'name' => 'Primary', 'sort_order' => 1]);

        $section = Section::where('code', 'primary')->first();
        $event = AuditEvent::where('entity_type', 'section')->where('action', 'create')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('create', $event->action);
        $this->assertSame((string) $section->id, $event->entity_id);
        $this->assertNull($event->before_json);
        $this->assertSame('primary', $event->after_json['code']);
    }

    public function test_section_update_logs_audit_event(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.view', 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);

        $this->patch(route('sections.update', $section), ['name' => 'Primary Updated']);

        $event = AuditEvent::where('entity_type', 'section')->where('action', 'update')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('Primary', $event->before_json['name']);
        $this->assertSame('Primary Updated', $event->after_json['name']);
    }

    public function test_section_delete_logs_audit_event(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'sections.manage');
        $this->actingAs($user);

        $section = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);

        $this->delete(route('sections.destroy', $section));

        $event = AuditEvent::where('entity_type', 'section')->where('action', 'delete')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('primary', $event->before_json['code']);
        $this->assertNull($event->after_json);
    }
}
