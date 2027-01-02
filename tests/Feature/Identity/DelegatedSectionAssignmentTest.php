<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Actions\AssignSectionAction;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Support\SectionsCard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** Delegated roles P4: heads and deputies give and take away sections for staff below them, only sections they look after. */
class DelegatedSectionAssignmentTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const REASON = 'Moving to the lower school this term';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->worldSetUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function id(string $code): int
    {
        return (int) Section::where('code', $code)->value('id');
    }

    /** @param  string[]  $codes */
    private function ids(array $codes): array
    {
        return array_map(fn (string $code) => $this->id($code), $codes);
    }

    private function heldCodes(User $user): array
    {
        return $user->fresh()->sections()->orderBy('sections.id')->pluck('code')->all();
    }

    /** @param  string[]  $codes */
    private function assignSections(User $actor, User $target, array $codes, ?string $version = null): TestResponse
    {
        return $this->actingAs($actor)->put(route('identity.staff.sections.update', $target), [
            'section_ids' => $this->ids($codes),
            'reason' => self::REASON,
            'version' => $version ?? app(EffectivePermissionService::class)->sectionsVersion($target->fresh()),
        ]);
    }

    public function test_a_head_gives_a_section_they_look_after_and_it_is_audited(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');

        $this->assignSections($head, $teacher, ['lower_secondary', 'igcse'])->assertSessionHasNoErrors();

        $this->assertSame(['lower_secondary', 'igcse'], $this->heldCodes($teacher));
        $event = AuditEvent::where('action', 'section.assigned')->latest('id')->first();
        $this->assertSame([$this->id('lower_secondary')], $event->before_json['sections']);
        $this->assertEqualsCanonicalizing($this->ids(['lower_secondary', 'igcse']), $event->after_json['sections']);
        $this->assertSame(self::REASON, $event->after_json['reason']);
        $this->assertSame(['head_of_secondary'], $event->after_json['actor_roles']);
    }

    public function test_a_head_cannot_give_a_section_they_do_not_look_after(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');

        $this->assignSections($head, $teacher, ['lower_secondary', 'a_level'])->assertSessionHasErrors(['sections' => SectionsCard::OUTSIDE_OWN]);

        $this->assertSame(['lower_secondary'], $this->heldCodes($teacher));
        $this->assertSame(0, AuditEvent::where('action', 'section.assigned')->count());
    }

    public function test_a_manager_cannot_leave_someone_with_no_section_but_an_admin_can(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');

        $this->assignSections($head, $teacher, [])->assertSessionHasErrors('sections');
        $this->assertSame(['lower_secondary'], $this->heldCodes($teacher));

        $this->assignSections($this->makeUser('admin'), $teacher, [])->assertSessionHasNoErrors();
        $this->assertSame([], $this->heldCodes($teacher));
    }

    public function test_a_teacher_with_both_primary_and_secondary_sections_can_only_be_changed_by_an_admin(): void
    {
        $both = $this->makeUser('subject_teacher', 'primary', 'igcse');

        foreach ([$this->makeUser('head_of_primary', 'primary'), $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse', 'a_level')] as $head) {
            $this->assignSections($head, $both, ['igcse'])->assertForbidden();
        }
        $this->assertSame(['primary', 'igcse'], $this->heldCodes($both));

        $this->assignSections($this->makeUser('admin'), $both, ['igcse'])->assertSessionHasNoErrors();
        $this->assertSame(['igcse'], $this->heldCodes($both));
    }

    public function test_the_profile_tells_a_head_why_there_is_no_card_for_a_person_who_also_works_elsewhere(): void
    {
        $both = $this->makeUser('subject_teacher', 'primary', 'igcse');
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse', 'a_level');

        $this->actingAs($head)->get(route('staff.show', $both))->assertOk()->assertInertia(fn ($page) => $page
            ->where('sectionsCard', null)
            ->where('sectionsNote', SectionsCard::NOTE_OTHER_SECTIONS));

        $this->actingAs($this->makeUser('admin'))->get(route('staff.show', $both))->assertInertia(fn ($page) => $page
            ->has('sectionsCard')
            ->where('sectionsNote', null));
    }

    public function test_a_person_with_no_section_is_out_of_a_heads_reach_and_only_an_admin_gives_the_first_one(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $nobody = $this->makeUser('homeroom_teacher');

        $this->assignSections($head, $nobody, ['primary'])->assertForbidden();
        $this->actingAs($head)->get(route('staff.show', $nobody))->assertForbidden();
        $this->actingAs($this->makeUser('admin'))->put(route('identity.staff.sections.update', $nobody), [
            'section_ids' => $this->ids(['primary']), 'reason' => self::REASON, 'version' => app(EffectivePermissionService::class)->sectionsVersion($nobody),
        ])->assertSessionHasNoErrors();
        $this->assertSame(['primary'], $this->heldCodes($nobody));
    }

    public function test_the_card_data_for_a_head_lists_own_sections_as_tickable_and_the_rest_with_the_reason(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');

        $this->actingAs($head)->get(route('staff.show', $teacher))->assertOk()->assertInertia(function ($page) {
            $page->where('sectionsNote', null)
                ->where('sectionsCard.canEmpty', false)
                ->where('sectionsCard.held', $this->ids(['lower_secondary']));
            $card = $page->toArray()['props']['sectionsCard'];
            $this->assertArrayNotHasKey((string) $this->id('lower_secondary'), (array) $card['disabled']);
            $this->assertArrayNotHasKey((string) $this->id('igcse'), (array) $card['disabled']);
            $this->assertSame(SectionsCard::OUTSIDE_OWN, ((array) $card['disabled'])[$this->id('a_level')]);
            $this->assertSame(SectionsCard::OUTSIDE_OWN, ((array) $card['disabled'])[$this->id('primary')]);
        });
    }

    public function test_the_same_sections_again_change_nothing_and_leave_no_audit_row(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');
        $version = app(EffectivePermissionService::class)->sectionsVersion($teacher);

        $this->assignSections($head, $teacher, ['lower_secondary'])->assertSessionHasNoErrors();

        $this->assertSame(0, AuditEvent::where('action', 'section.assigned')->count());
        $this->assertSame($version, app(EffectivePermissionService::class)->sectionsVersion($teacher->fresh()));
    }

    public function test_a_stale_form_is_refused_and_nothing_changes(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');
        $stale = app(EffectivePermissionService::class)->sectionsVersion($teacher);
        $teacher->sections()->sync($this->ids(['lower_secondary', 'igcse']));

        $this->assignSections($head, $teacher, ['igcse'], $stale)->assertSessionHasErrors('version');

        $this->assertSame(['lower_secondary', 'igcse'], $this->heldCodes($teacher));
    }

    public function test_the_ladder_refuses_yourself_a_peer_and_someone_above(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $peer = $this->makeUser('head_of_secondary', 'lower_secondary');
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary', 'igcse');

        $this->assignSections($head, $head, ['lower_secondary'])->assertForbidden();
        $this->assignSections($head, $peer, ['lower_secondary', 'igcse'])->assertForbidden();
        $this->assignSections($deputy, $head, ['lower_secondary'])->assertForbidden();
        $this->assertSame(['lower_secondary'], $this->heldCodes($peer));
    }

    public function test_nobody_changes_their_own_sections_not_even_an_admin(): void
    {
        $admin = $this->makeUser('admin', 'primary');

        $this->assignSections($admin, $admin, ['primary', 'igcse'])->assertForbidden();
        $this->assertSame(['primary'], $this->heldCodes($admin));
    }

    public function test_an_admin_cannot_change_another_admin_or_a_super_admin_but_a_super_admin_can(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin', 'primary');
        $super = $this->makeUser('super_admin', 'primary');

        $this->assignSections($admin, $otherAdmin, ['primary', 'igcse'])->assertForbidden();
        $this->assignSections($admin, $super, ['igcse'])->assertForbidden();
        $this->assignSections($super, $otherAdmin, ['primary', 'igcse'])->assertSessionHasNoErrors();
        $this->assertSame(['primary', 'igcse'], $this->heldCodes($otherAdmin));
    }

    public function test_a_manager_who_lost_the_role_a_moment_ago_cannot_finish_the_change(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');
        $staleHead = User::findOrFail($head->id);
        $staleHead->getAllPermissions();

        User::findOrFail($head->id)->syncRoles(['subject_teacher']);

        $this->expectException(AuthorizationException::class);

        try {
            (new AssignSectionAction)->execute($staleHead, $teacher, $this->ids(['lower_secondary', 'igcse']), self::REASON, app(EffectivePermissionService::class)->sectionsVersion($teacher));
        } finally {
            $this->assertSame(['lower_secondary'], $this->heldCodes($teacher));
        }
    }

    public function test_the_import_and_creation_path_still_lets_an_admin_set_another_admins_sections_but_never_a_super_admins(): void
    {
        $admin = $this->makeUser('admin');
        $otherAdmin = $this->makeUser('admin', 'primary');
        $super = $this->makeUser('super_admin', 'primary');

        (new AssignSectionAction)->execute($admin, $otherAdmin, $this->ids(['primary', 'igcse']), self::REASON);
        $this->assertSame(['primary', 'igcse'], $this->heldCodes($otherAdmin));

        $this->expectException(\InvalidArgumentException::class);
        (new AssignSectionAction)->execute($admin, $super, $this->ids(['igcse']), self::REASON);
    }

    public function test_a_teacher_a_parent_and_a_head_who_lost_the_permission_are_refused(): void
    {
        $target = $this->makeUser('subject_teacher', 'lower_secondary');

        $this->assignSections($this->makeUser('subject_teacher', 'lower_secondary'), $target, ['lower_secondary'])->assertForbidden();
        $this->assignSections($this->makeUser('parent'), $target, ['lower_secondary'])->assertForbidden();

        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        Role::findByName('head_of_secondary')->revokePermissionTo('staff.sections.assign_below');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assignSections($head, $target, ['lower_secondary', 'igcse'])->assertForbidden();
        $this->assertSame(['lower_secondary'], $this->heldCodes($target));
    }

    public function test_a_manager_cannot_take_a_section_away_while_the_person_still_works_there_but_an_admin_can(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary', 'igcse');
        $this->assignTeacher($teacher, $this->classOf('Year 10'), $this->makeSubject('Physics', 'igcse'));

        $response = $this->assignSections($head, $teacher, ['lower_secondary']);

        $response->assertSessionHasErrors('sections');
        $this->assertStringContainsString('still has 1 class or subject assignment in', session('errors')->first('sections'));
        $this->assertSame(['lower_secondary', 'igcse'], $this->heldCodes($teacher));

        $this->assignSections($this->makeUser('admin'), $teacher, ['lower_secondary'])->assertSessionHasNoErrors();
        $this->assertSame(['lower_secondary'], $this->heldCodes($teacher));
    }

    public function test_assignments_from_a_past_year_do_not_block_a_removal(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary', 'igcse');
        $lastYear = AcademicYear::factory()->create(['is_current' => false]);
        $this->assignTeacher($teacher, $this->classOf('Year 10'), $this->makeSubject('Physics', 'igcse'), $lastYear);

        $this->assignSections($head, $teacher, ['lower_secondary'])->assertSessionHasNoErrors();

        $this->assertSame(['lower_secondary'], $this->heldCodes($teacher));
    }

    public function test_class_staff_rows_also_block_a_managers_removal(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $homeroom = $this->makeUser('homeroom_teacher', 'lower_secondary', 'igcse');
        $this->makeHomeroom($homeroom, $this->classOf('Year 10'));

        $this->assignSections($head, $homeroom, ['lower_secondary'])->assertSessionHasErrors('sections');
        $this->assertSame(['lower_secondary', 'igcse'], $this->heldCodes($homeroom));
    }

    public function test_the_card_shows_a_manager_which_sections_are_locked_and_an_admin_only_a_warning(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary', 'igcse');
        $this->assignTeacher($teacher, $this->classOf('Year 10'), $this->makeSubject('Physics', 'igcse'));
        $igcse = (string) $this->id('igcse');

        $this->actingAs($head)->get(route('staff.show', $teacher))->assertInertia(function ($page) use ($igcse) {
            $card = $page->toArray()['props']['sectionsCard'];
            $this->assertArrayHasKey($igcse, (array) $card['locked']);
            $this->assertSame([], (array) $card['warnings']);
        });
        $this->actingAs($this->makeUser('admin'))->get(route('staff.show', $teacher))->assertInertia(function ($page) use ($igcse) {
            $card = $page->toArray()['props']['sectionsCard'];
            $this->assertSame([], (array) $card['locked']);
            $this->assertArrayHasKey($igcse, (array) $card['warnings']);
            $this->assertTrue($card['canEmpty']);
        });
    }

    public function test_the_role_restrictions_still_apply_to_an_admin(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');

        $this->assignSections($this->makeUser('admin'), $deputy, ['lower_secondary', 'primary'])->assertSessionHasErrors('sections');
        $this->assertSame(['lower_secondary'], $this->heldCodes($deputy));
    }

    public function test_changes_are_limited_to_twenty_a_minute_per_person(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');
        RateLimiter::clear('role-delegate:'.$head->id);

        for ($i = 0; $i < 20; $i++) {
            $this->assignSections($head, $teacher, ['lower_secondary']);
        }

        $this->assignSections($head, $teacher, ['lower_secondary'])->assertStatus(429);
    }

    public function test_a_parent_only_target_and_unknown_sections_are_refused_by_the_request(): void
    {
        $head = $this->makeUser('head_of_secondary', 'lower_secondary');
        $teacher = $this->makeUser('subject_teacher', 'lower_secondary');

        $this->actingAs($head)->put(route('identity.staff.sections.update', $teacher), ['section_ids' => [99999], 'reason' => self::REASON, 'version' => 'x'])
            ->assertSessionHasErrors('section_ids.0');
        $this->actingAs($head)->put(route('identity.staff.sections.update', $teacher), ['section_ids' => $this->ids(['lower_secondary']), 'reason' => 'short', 'version' => 'x'])
            ->assertSessionHasErrors('reason');
    }

    public function test_the_migration_gives_the_permission_to_existing_roles_once_and_changes_nothing_else(): void
    {
        $roles = ['admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];
        foreach ($roles as $name) {
            Role::findByName($name)->revokePermissionTo('staff.sections.assign_below');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $ids = Role::whereIn('name', $roles)->pluck('id');
        $snapshot = fn () => DB::table('role_has_permissions')->whereNotIn('role_id', $ids)->orderBy('role_id')->orderBy('permission_id')->get()->map(fn ($r) => (array) $r)->all();
        $before = $snapshot();
        $counts = Role::whereIn('name', $roles)->withCount('permissions')->pluck('permissions_count', 'name')->all();

        $migration = require database_path('migrations/2027_01_06_000004_give_managers_assign_sections.php');
        $migration->up();
        $migration->up();

        foreach ($roles as $name) {
            $this->assertTrue(Role::findByName($name)->hasPermissionTo('staff.sections.assign_below'), $name);
            $this->assertSame($counts[$name] + 1, Role::findByName($name)->permissions()->count(), $name);
        }
        $this->assertSame($before, $snapshot());
        $this->assertSame(5, AuditEvent::where('action', 'role.permission_added_by_migration')->where('after_json->permission', 'staff.sections.assign_below')->count());
    }
}
