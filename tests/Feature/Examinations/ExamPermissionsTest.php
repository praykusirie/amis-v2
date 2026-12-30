<?php

namespace Tests\Feature\Examinations;

use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Support\AllowedNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The grant for databases that already have roles, and which teachers are offered the menu entry. */
class ExamPermissionsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    /** Puts the roles back to how a database looked before this phase, then runs the migration. */
    private function migrateFromBefore(?callable $between = null): void
    {
        Permission::where('name', 'examinations.windows.manage')->delete();
        Role::findByName('head_of_primary')->revokePermissionTo('examinations.review');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $between && $between();

        (require database_path('migrations/2027_01_05_000002_grant_examination_permissions.php'))->up();
    }

    private function holds(string $role, string $permission): bool
    {
        return Role::findByName($role)->hasPermissionTo($permission);
    }

    public function test_an_existing_database_gets_the_grants_and_they_are_audited(): void
    {
        $this->migrateFromBefore();

        foreach (['admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'] as $role) {
            $this->assertTrue($this->holds($role, 'examinations.windows.manage'), $role);
        }
        $this->assertFalse($this->holds('subject_teacher', 'examinations.windows.manage'));
        $this->assertTrue($this->holds('head_of_primary', 'examinations.review'));
        $this->assertFalse($this->holds('head_of_secondary', 'examinations.review'));
        $this->assertFalse($this->holds('deputy_upper_secondary', 'examinations.review'));
        $this->assertGreaterThan(0, DB::table('audit_events')->where('action', 'role.permission_added_by_migration')->count());
    }

    public function test_a_head_of_primary_role_the_owner_has_changed_is_left_alone(): void
    {
        $this->migrateFromBefore(function (): void {
            AuditService::log(null, 'role.permissions_changed', Role::class, Role::findByName('head_of_primary')->id);
        });

        $this->assertFalse($this->holds('head_of_primary', 'examinations.review'));
    }

    public function test_the_menu_entry_is_offered_only_to_someone_with_a_class_and_subject(): void
    {
        $this->worldSetUp();
        $teacher = $this->makeUser('assistant_teacher', 'igcse');
        $this->assertContains('exams.index', app(AllowedNavigation::class)->deniedFor($teacher));

        $this->assignTeacher($teacher, $this->classOf('Year 10'), $this->makeSubject('Physics', 'igcse'));
        $this->assertNotContains('exams.index', app(AllowedNavigation::class)->deniedFor($teacher->fresh()));
        $this->assertNotContains('exams.index', app(AllowedNavigation::class)->deniedFor($this->makeUser('admin')));
    }
}
