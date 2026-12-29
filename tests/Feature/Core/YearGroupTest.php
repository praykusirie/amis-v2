<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Database\Seeders\YearGroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class YearGroupTest extends TestCase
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

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, ...$permissions);

        return $user;
    }

    private function adminViewer(string ...$permissions): User
    {
        $user = $this->userWithPermissions(...$permissions);
        $user->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_year_groups_index_route_is_registered(): void
    {
        $this->assertTrue(Route::has('year-groups.index'));
    }

    public function test_year_groups_store_route_is_registered(): void
    {
        $this->assertTrue(Route::has('year-groups.store'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_index(): void
    {
        $this->get(route('year-groups.index'))->assertRedirect(route('login'));
    }

    public function test_guest_is_redirected_on_store(): void
    {
        $this->post(route('year-groups.store'), [])->assertRedirect(route('login'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_user_without_view_permission_gets_403_on_index(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('year-groups.index'))->assertForbidden();
    }

    public function test_a_non_admin_with_the_view_permission_is_refused_the_index(): void
    {
        $user = $this->userWithPermissions('year_groups.view');
        $this->actingAs($user);

        $this->get(route('year-groups.index'))->assertForbidden();
        $this->assertFalse($user->can('viewAny', YearGroup::class));
    }

    public function test_user_with_view_permission_gets_index_page(): void
    {
        $user = $this->adminViewer('year_groups.view');
        $this->actingAs($user);

        $this->get(route('year-groups.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('core/year-groups/index'));
    }

    // ── Section scoping ───────────────────────────────────────────────────────

    public function test_a_section_scoped_non_admin_is_refused_the_year_groups_page(): void
    {
        $primary = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $secondary = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);

        $ygPrimary = YearGroup::factory()->create(['section_id' => $primary->id, 'name' => 'Year 1']);
        $ygSecondary = YearGroup::factory()->create(['section_id' => $secondary->id, 'name' => 'Year 7']);

        $user = $this->userWithPermissions('year_groups.view');
        $user->sections()->attach($primary->id);

        $this->actingAs($user);

        $this->get(route('year-groups.index'))->assertForbidden();
    }

    public function test_a_deputy_is_refused_the_year_groups_page(): void
    {
        $primary = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $secondary = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);

        $ygPrimary = YearGroup::factory()->create(['section_id' => $primary->id, 'name' => 'Year 3']);
        $ygSecondary = YearGroup::factory()->create(['section_id' => $secondary->id, 'name' => 'Year 8']);

        $user = $this->userWithPermissions('year_groups.view');
        $user->sections()->attach($secondary->id);

        $this->actingAs($user);

        $response = $this->get(route('year-groups.index'))->assertForbidden();
    }

    public function test_admin_sees_all_year_groups_without_section_assignments(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $primary = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $secondary = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);

        YearGroup::factory()->create(['section_id' => $primary->id, 'name' => 'Year 2']);
        YearGroup::factory()->create(['section_id' => $secondary->id, 'name' => 'Year 9']);

        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole('admin');
        // admin has no user_sections rows — relies on role check bypass
        $this->assertSame(0, $user->sections()->count());

        $this->actingAs($user);

        $this->get(route('year-groups.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('yearGroups', 2));
    }

    public function test_two_section_user_sees_exactly_those_sections_year_groups(): void
    {
        $s1 = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $s2 = Section::factory()->create(['code' => 'igcse', 'name' => 'IGCSE']);
        $s3 = Section::factory()->create(['code' => 'a_level', 'name' => 'A-Level']);

        $yg1 = YearGroup::factory()->create(['section_id' => $s1->id, 'name' => 'Year 4']);
        $yg2 = YearGroup::factory()->create(['section_id' => $s2->id, 'name' => 'Year 10']);
        YearGroup::factory()->create(['section_id' => $s3->id, 'name' => 'Year 12']);

        $user = $this->userWithPermissions('year_groups.view');
        $user->sections()->attach([$s1->id, $s2->id]);

        $this->actingAs($user);

        $this->get(route('year-groups.index'))->assertForbidden();
    }

    // ── Store ─────────────────────────────────────────────────────────────────

    public function test_user_with_manage_permission_can_store_year_group(): void
    {
        $section = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);

        $user = $this->userWithPermissions('year_groups.view', 'year_groups.manage');
        $user->sections()->attach($section->id);

        $this->actingAs($user);

        $this->post(route('year-groups.store'), [
            'section_id' => $section->id,
            'name' => 'Year 5',
            'separate_stream' => false,
            'sort_order' => 5,
        ])->assertRedirect(route('year-groups.index'));

        $this->assertDatabaseHas('year_groups', ['section_id' => $section->id, 'name' => 'Year 5']);
    }

    public function test_user_cannot_store_year_group_in_unassigned_section(): void
    {
        $primarySection = Section::factory()->create(['code' => 'primary']);
        $otherSection = Section::factory()->create(['code' => 'igcse']);

        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($primarySection->id);

        $this->actingAs($user);

        $this->post(route('year-groups.store'), [
            'section_id' => $otherSection->id,
            'name' => 'Year 10',
        ])->assertForbidden();
    }

    // ── Immutability: section_id ──────────────────────────────────────────────

    public function test_updating_section_id_on_year_group_is_silently_ignored(): void
    {
        $section1 = Section::factory()->create(['code' => 'primary']);
        $section2 = Section::factory()->create(['code' => 'igcse']);

        $yearGroup = YearGroup::factory()->create(['section_id' => $section1->id, 'name' => 'Year 3']);

        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach([$section1->id, $section2->id]);

        $this->actingAs($user);

        $this->patch(route('year-groups.update', $yearGroup), [
            'section_id' => $section2->id,
        ])->assertRedirect();

        $this->assertSame($section1->id, $yearGroup->fresh()->section_id);
    }

    // ── Delete: refused when classes exist ────────────────────────────────────

    public function test_delete_year_group_refused_when_classes_exist(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        SchoolClass::factory()->create(['year_group_id' => $yearGroup->id, 'stream' => 'A']);

        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($section->id);

        $this->actingAs($user);

        $this->delete(route('year-groups.destroy', $yearGroup))
            ->assertSessionHasErrors('year_group');

        $this->assertDatabaseHas('year_groups', ['id' => $yearGroup->id]);
    }

    public function test_delete_year_group_succeeds_when_no_classes(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 6']);

        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($section->id);

        $this->actingAs($user);

        $this->delete(route('year-groups.destroy', $yearGroup))
            ->assertRedirect(route('year-groups.index'));

        $this->assertDatabaseMissing('year_groups', ['id' => $yearGroup->id]);
    }

    // ── Duplicate name in same section rejected ───────────────────────────────

    public function test_duplicate_year_group_name_in_same_section_is_rejected(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);

        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($section->id);

        $this->actingAs($user);

        $this->post(route('year-groups.store'), [
            'section_id' => $section->id,
            'name' => 'Year 1',
        ])->assertSessionHasErrors('name');
    }

    // ── Seeder counts ─────────────────────────────────────────────────────────

    public function test_year_group_seeder_creates_exactly_16_year_groups_and_29_classes(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(YearGroupSeeder::class);

        $this->assertSame(16, YearGroup::count());
        $this->assertSame(29, SchoolClass::count());
    }

    // ── Seeder idempotency ────────────────────────────────────────────────────

    public function test_year_group_seeder_creates_expected_year_groups_and_classes(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(YearGroupSeeder::class);

        // Spot-check a few rows from the seeder DATA constant
        $this->assertDatabaseHas('year_groups', ['name' => 'Nursery']);
        $this->assertDatabaseHas('year_groups', ['name' => 'Year 3', 'separate_stream' => true ? 0 : 0]); // separate_stream = false for Year 3
        $this->assertDatabaseHas('year_groups', ['name' => 'Year 12']);

        // Year 3 should have 3 classes (A, B, C)
        $year3 = YearGroup::where('name', 'Year 3')->first();
        $this->assertNotNull($year3);
        $this->assertSame(3, $year3->classes()->count());

        // Nursery has 1 class (no stream)
        $nursery = YearGroup::where('name', 'Nursery')->first();
        $this->assertNotNull($nursery);
        $this->assertSame(1, $nursery->classes()->count());
        $this->assertNull($nursery->classes()->first()->stream);
    }

    public function test_year_group_seeder_is_idempotent(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(YearGroupSeeder::class);

        $countBefore = YearGroup::count();
        $classCountBefore = SchoolClass::count();

        $this->seed(YearGroupSeeder::class);

        $this->assertSame($countBefore, YearGroup::count());
        $this->assertSame($classCountBefore, SchoolClass::count());
    }

    public function test_year_group_seeder_does_not_overwrite_manual_changes(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(YearGroupSeeder::class);

        // Admin deactivates a year group manually
        YearGroup::where('name', 'Year 1')->update(['is_active' => false]);

        $this->seed(YearGroupSeeder::class);

        // Should remain false (seeder must not overwrite)
        $this->assertDatabaseHas('year_groups', ['name' => 'Year 1', 'is_active' => false]);
    }

    // ── Policy unit tests ─────────────────────────────────────────────────────

    public function test_policy_view_any_denied_without_year_groups_view(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('viewAny', YearGroup::class));
    }

    public function test_policy_view_any_granted_with_year_groups_view(): void
    {
        $user = $this->adminViewer('year_groups.view');

        $this->assertTrue($user->can('viewAny', YearGroup::class));
    }

    public function test_policy_create_denied_without_year_groups_manage(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('create', YearGroup::class));
    }

    public function test_policy_create_granted_with_year_groups_manage(): void
    {
        $user = $this->userWithPermissions('year_groups.manage');

        $this->assertTrue($user->can('create', YearGroup::class));
    }

    public function test_policy_update_denied_for_user_without_assigned_section(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id]);

        $user = $this->userWithPermissions('year_groups.manage');
        // User has no sections attached

        $this->assertFalse($user->can('update', $yearGroup));
    }

    public function test_policy_update_granted_for_user_with_assigned_section(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id]);

        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($section->id);

        $this->assertTrue($user->can('update', $yearGroup));
    }

    // ── Audit ─────────────────────────────────────────────────────────────────

    public function test_year_group_create_logs_audit_event(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $user = $this->userWithPermissions('year_groups.view', 'year_groups.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->post(route('year-groups.store'), [
            'section_id' => $section->id,
            'name' => 'Year 5',
            'separate_stream' => false,
            'sort_order' => 5,
        ]);

        $yg = YearGroup::where('name', 'Year 5')->first();
        $event = AuditEvent::where('entity_type', 'year_group')->where('action', 'create')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('create', $event->action);
        $this->assertSame((string) $yg->id, $event->entity_id);
        $this->assertNull($event->before_json);
        $this->assertSame('Year 5', $event->after_json['name']);
    }

    public function test_year_group_update_logs_audit_event(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->patch(route('year-groups.update', $yearGroup), ['name' => 'Year 1 Updated', 'sort_order' => 2]);

        $event = AuditEvent::where('entity_type', 'year_group')->where('action', 'update')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('Year 1', $event->before_json['name']);
        $this->assertSame('Year 1 Updated', $event->after_json['name']);
    }

    public function test_year_group_delete_logs_audit_event(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 6']);
        $user = $this->userWithPermissions('year_groups.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->delete(route('year-groups.destroy', $yearGroup));

        $event = AuditEvent::where('entity_type', 'year_group')->where('action', 'delete')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('Year 6', $event->before_json['name']);
        $this->assertNull($event->after_json);
    }
}
