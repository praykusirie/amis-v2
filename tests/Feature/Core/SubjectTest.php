<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\DeactivateSubjectAction;
use App\Modules\Core\Actions\StoreSubjectAction;
use App\Modules\Core\Actions\UpdateSubjectAction;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SubjectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p]);
        }
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_subjects_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('subjects.index'));
        $this->assertTrue(Route::has('subjects.create'));
        $this->assertTrue(Route::has('subjects.store'));
        $this->assertTrue(Route::has('subjects.edit'));
        $this->assertTrue(Route::has('subjects.update'));
        $this->assertTrue(Route::has('subjects.deactivate'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_subjects_index(): void
    {
        $this->get(route('subjects.index'))->assertRedirect(route('login'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_user_without_subjects_manage_gets_403_on_index(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('subjects.index'))->assertForbidden();
    }

    public function test_user_with_subjects_manage_gets_index_page(): void
    {
        $user = $this->userWith('subjects.manage');
        $this->actingAs($user);

        $this->get(route('subjects.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('teaching/subjects/index'));
    }

    public function test_user_without_subjects_manage_gets_403_on_create(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('subjects.create'))->assertForbidden();
    }

    // ── StoreSubjectAction ─────────────────────────────────────────────────────

    public function test_store_subject_requires_subjects_manage_permission(): void
    {
        $actor = User::factory()->create();
        $section = Section::factory()->create();
        $action = new StoreSubjectAction;

        $this->expectException(AuthorizationException::class);

        $action->execute([
            'section_id' => $section->id,
            'name' => 'Mathematics',
        ], $actor);
    }

    public function test_store_subject_checks_section_access_for_non_admin(): void
    {
        $actor = $this->userWith('subjects.manage');
        $section = Section::factory()->create();
        $action = new StoreSubjectAction;

        // Actor has no sections — section access check should refuse.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('You do not have access to this section.');

        $action->execute([
            'section_id' => $section->id,
            'name' => 'Mathematics',
        ], $actor);
    }

    public function test_store_subject_creates_and_audits(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('subjects.manage');
        // Give actor access to the section.
        $actor->sections()->attach($section->id);
        $action = new StoreSubjectAction;

        $subject = $action->execute([
            'section_id' => $section->id,
            'name' => 'Physics',
            'is_optional' => false,
        ], $actor);

        $this->assertDatabaseHas('subjects', ['name' => 'Physics', 'section_id' => $section->id]);
        $this->assertTrue($subject->is_active);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'subject.created',
            'entity_type' => Subject::class,
            'entity_id' => $subject->id,
        ]);
    }

    // ── DeactivateSubjectAction ───────────────────────────────────────────────

    public function test_deactivate_sets_is_active_false(): void
    {
        $actor = $this->userWith('subjects.manage');
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);
        $subject = Subject::factory()->create(['section_id' => $section->id, 'is_active' => true]);
        $action = new DeactivateSubjectAction;

        $action->execute($subject, $actor);

        $this->assertFalse($subject->fresh()->is_active);
        $this->assertDatabaseHas('audit_events', ['action' => 'subject.deactivated']);
    }

    public function test_deactivate_already_inactive_throws(): void
    {
        $actor = $this->userWith('subjects.manage');
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);
        $subject = Subject::factory()->inactive()->create(['section_id' => $section->id]);
        $action = new DeactivateSubjectAction;

        $this->expectException(\InvalidArgumentException::class);

        $action->execute($subject, $actor);
    }

    // ── UpdateSubjectAction ───────────────────────────────────────────────────

    public function test_update_subject_changes_name_and_audits(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('subjects.manage');
        $actor->sections()->attach($section->id);
        $subject = Subject::factory()->create(['section_id' => $section->id, 'name' => 'Old Name']);
        $action = new UpdateSubjectAction;

        $action->execute(['name' => 'New Name'], $subject, $actor);

        $this->assertEquals('New Name', $subject->fresh()->name);
        $this->assertDatabaseHas('audit_events', ['action' => 'subject.updated']);
    }
}
