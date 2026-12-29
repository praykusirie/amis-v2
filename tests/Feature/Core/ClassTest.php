<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClassTest extends TestCase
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

    private function leaderWith(string $role, string ...$permissions): User
    {
        $user = $this->userWithPermissions(...$permissions);
        $user->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $user->assignRole(Role::firstOrCreate(['name' => $role]));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, ...$permissions);

        return $user;
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_classes_index_route_is_registered(): void
    {
        $this->assertTrue(Route::has('classes.index'));
    }

    public function test_classes_store_route_is_registered(): void
    {
        $this->assertTrue(Route::has('classes.store'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_index(): void
    {
        $this->get(route('classes.index'))->assertRedirect(route('login'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_user_without_view_permission_gets_403_on_index(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('classes.index'))->assertForbidden();
    }

    public function test_user_with_view_permission_gets_index_page(): void
    {
        $user = $this->userWithPermissions('classes.view');
        $this->actingAs($user);

        $this->get(route('classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('core/classes/index'));
    }

    // ── Display names ─────────────────────────────────────────────────────────

    public function test_display_name_no_stream_returns_year_group_name(): void
    {
        $section = Section::factory()->create(['code' => 'a_level']);
        $yg = YearGroup::factory()->create([
            'section_id' => $section->id,
            'name' => 'Year 12',
            'separate_stream' => false,
        ]);
        $class = SchoolClass::factory()->noStream()->create(['year_group_id' => $yg->id]);

        $this->assertSame('Year 12', $class->display_name);
    }

    public function test_display_name_with_stream_no_separator_concatenates(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg = YearGroup::factory()->create([
            'section_id' => $section->id,
            'name' => 'Year 1',
            'separate_stream' => false,
        ]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A']);

        $this->assertSame('Year 1A', $class->display_name);
    }

    public function test_display_name_with_separate_stream_adds_space(): void
    {
        $section = Section::factory()->create(['code' => 'early_years']);
        $yg = YearGroup::factory()->create([
            'section_id' => $section->id,
            'name' => 'Senior',
            'separate_stream' => true,
        ]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A']);

        $this->assertSame('Senior A', $class->display_name);
    }

    public function test_display_name_nursery_no_stream(): void
    {
        $section = Section::factory()->create(['code' => 'early_years']);
        $yg = YearGroup::factory()->create([
            'section_id' => $section->id,
            'name' => 'Nursery',
            'separate_stream' => false,
        ]);
        $class = SchoolClass::factory()->noStream()->create(['year_group_id' => $yg->id]);

        $this->assertSame('Nursery', $class->display_name);
    }

    // ── Stream uniqueness (MariaDB generated column) ──────────────────────────

    public function test_two_classes_with_null_stream_in_same_year_group_are_rejected(): void
    {
        $section = Section::factory()->create(['code' => 'a_level']);
        $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 12']);

        SchoolClass::create(['year_group_id' => $yg->id, 'stream' => null, 'is_active' => true]);

        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->post(route('classes.store'), [
            'year_group_id' => $yg->id,
            'stream' => '',
        ])->assertSessionHasErrors('stream');
    }

    public function test_two_classes_with_same_stream_in_same_year_group_are_rejected(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        SchoolClass::create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);

        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->post(route('classes.store'), [
            'year_group_id' => $yg->id,
            'stream' => 'A',
        ])->assertSessionHasErrors('stream');
    }

    public function test_same_stream_in_different_year_groups_is_allowed(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg1 = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $yg2 = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 2']);

        SchoolClass::create(['year_group_id' => $yg1->id, 'stream' => 'A', 'is_active' => true]);

        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->post(route('classes.store'), [
            'year_group_id' => $yg2->id,
            'stream' => 'A',
        ])->assertRedirect(route('classes.index'));

        $this->assertDatabaseHas('classes', ['year_group_id' => $yg2->id, 'stream' => 'A']);
    }

    // ── Class deactivation via update ─────────────────────────────────────────

    public function test_class_can_be_deactivated_via_update(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'B', 'is_active' => true]);

        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->patch(route('classes.update', $class), ['is_active' => false])
            ->assertRedirect(route('classes.index'));

        $this->assertDatabaseHas('classes', ['id' => $class->id, 'is_active' => false]);
    }

    // ── Immutability: year_group_id ───────────────────────────────────────────

    public function test_updating_year_group_id_on_class_is_silently_ignored(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg1 = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $yg2 = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 2']);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg1->id, 'stream' => 'A']);

        $user = $this->userWithPermissions('classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->patch(route('classes.update', $class), [
            'year_group_id' => $yg2->id,
        ])->assertRedirect();

        $this->assertSame($yg1->id, $class->fresh()->year_group_id);
    }

    // ── Policy unit tests ─────────────────────────────────────────────────────

    public function test_policy_view_any_denied_without_classes_view(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('viewAny', SchoolClass::class));
    }

    public function test_policy_view_any_granted_with_classes_view(): void
    {
        $user = $this->userWithPermissions('classes.view');

        $this->assertTrue($user->can('viewAny', SchoolClass::class));
    }

    public function test_policy_create_denied_without_classes_manage(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('create', SchoolClass::class));
    }

    // ── Section scoping ───────────────────────────────────────────────────────

    public function test_user_scoped_to_primary_cannot_see_secondary_classes(): void
    {
        $primary = Section::factory()->create(['code' => 'primary']);
        $secondary = Section::factory()->create(['code' => 'lower_secondary']);

        $ygP = YearGroup::factory()->create(['section_id' => $primary->id, 'name' => 'Year 1']);
        $ygS = YearGroup::factory()->create(['section_id' => $secondary->id, 'name' => 'Year 7']);

        $classP = SchoolClass::factory()->create(['year_group_id' => $ygP->id, 'stream' => 'A']);
        SchoolClass::factory()->create(['year_group_id' => $ygS->id, 'stream' => 'A']);

        $user = $this->leaderWith('head_of_primary', 'classes.view');
        $user->sections()->attach($primary->id);
        $this->actingAs($user);

        $this->get(route('classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('classes', 1)
                ->where('classes.0.id', $classP->id)
            );
    }

    public function test_deputy_primary_cannot_see_secondary_classes(): void
    {
        $primary = Section::factory()->create(['code' => 'primary']);
        $secondary = Section::factory()->create(['code' => 'lower_secondary']);

        $ygP = YearGroup::factory()->create(['section_id' => $primary->id, 'name' => 'Year 3']);
        $ygS = YearGroup::factory()->create(['section_id' => $secondary->id, 'name' => 'Year 8']);

        SchoolClass::factory()->create(['year_group_id' => $ygP->id, 'stream' => 'B']);
        SchoolClass::factory()->create(['year_group_id' => $ygS->id, 'stream' => 'C']);

        $user = $this->leaderWith('head_of_primary', 'classes.view');
        $user->sections()->attach($primary->id);
        $this->actingAs($user);

        $this->get(route('classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('classes', 1));
    }

    public function test_deputy_lower_secondary_cannot_see_primary_classes(): void
    {
        $primary = Section::factory()->create(['code' => 'primary']);
        $secondary = Section::factory()->create(['code' => 'lower_secondary']);

        $ygP = YearGroup::factory()->create(['section_id' => $primary->id, 'name' => 'Year 3']);
        $ygS = YearGroup::factory()->create(['section_id' => $secondary->id, 'name' => 'Year 8']);

        SchoolClass::factory()->create(['year_group_id' => $ygP->id, 'stream' => 'B']);
        SchoolClass::factory()->create(['year_group_id' => $ygS->id, 'stream' => 'C']);

        $user = $this->leaderWith('deputy_lower_secondary', 'classes.view');
        $user->sections()->attach($secondary->id);
        $this->actingAs($user);

        $this->get(route('classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('classes', 1));
    }

    public function test_two_section_user_sees_exactly_their_classes(): void
    {
        $s1 = Section::factory()->create(['code' => 'primary']);
        $s2 = Section::factory()->create(['code' => 'igcse']);
        $s3 = Section::factory()->create(['code' => 'a_level']);

        $yg1 = YearGroup::factory()->create(['section_id' => $s1->id, 'name' => 'Year 1']);
        $yg2 = YearGroup::factory()->create(['section_id' => $s2->id, 'name' => 'Year 10']);
        $yg3 = YearGroup::factory()->create(['section_id' => $s3->id, 'name' => 'Year 12']);

        SchoolClass::factory()->create(['year_group_id' => $yg1->id, 'stream' => 'A']);
        SchoolClass::factory()->create(['year_group_id' => $yg2->id, 'stream' => 'A']);
        SchoolClass::factory()->noStream()->create(['year_group_id' => $yg3->id]);

        $user = $this->leaderWith('head_of_primary', 'classes.view');
        $user->sections()->attach([$s1->id, $s2->id]);
        $this->actingAs($user);

        $this->get(route('classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('classes', 2));
    }

    public function test_creating_class_in_unassigned_section_is_refused(): void
    {
        $assigned = Section::factory()->create(['code' => 'primary']);
        $unassigned = Section::factory()->create(['code' => 'lower_secondary']);

        $yg = YearGroup::factory()->create(['section_id' => $unassigned->id, 'name' => 'Year 7']);

        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($assigned->id);
        $this->actingAs($user);

        $this->post(route('classes.store'), [
            'year_group_id' => $yg->id,
            'stream' => 'A',
        ])->assertForbidden();
    }

    // ── Audit ─────────────────────────────────────────────────────────────────

    public function test_class_create_logs_audit_event(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->post(route('classes.store'), ['year_group_id' => $yg->id, 'stream' => 'A']);

        $class = SchoolClass::where('stream', 'A')->first();
        $event = AuditEvent::where('entity_type', 'class')->where('action', 'create')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame((string) $class->id, $event->entity_id);
        $this->assertNull($event->before_json);
        $this->assertSame('A', $event->after_json['stream']);
    }

    public function test_class_update_logs_audit_event(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);
        $user = $this->userWithPermissions('classes.view', 'classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->patch(route('classes.update', $class), ['is_active' => false]);

        $event = AuditEvent::where('entity_type', 'class')->where('action', 'update')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertTrue((bool) $event->before_json['is_active']);
        $this->assertFalse((bool) $event->after_json['is_active']);
    }

    public function test_class_delete_logs_audit_event(): void
    {
        $section = Section::factory()->create(['code' => 'primary']);
        $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'B']);
        $user = $this->userWithPermissions('classes.manage');
        $user->sections()->attach($section->id);
        $this->actingAs($user);

        $this->delete(route('classes.destroy', $class));

        $event = AuditEvent::where('entity_type', 'class')->where('action', 'delete')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('B', $event->before_json['stream']);
        $this->assertNull($event->after_json);
    }
}
