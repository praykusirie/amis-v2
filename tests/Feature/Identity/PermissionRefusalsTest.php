<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Support\PermissionRefusals;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** The words on a disabled switch must never disagree with what the server does. */
class PermissionRefusalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(string $role, array $sections = ['primary']): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $user = $factory->create();
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

        return $user;
    }

    /** True when the Action accepts, false when it refuses. The change is rolled back so every permission is tried on the same person. */
    private function accepts(callable $run): bool
    {
        DB::beginTransaction();
        try {
            $run();

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        } finally {
            DB::rollBack();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function test_the_words_agree_with_the_actions_for_every_permission_and_every_kind_of_manager(): void
    {
        $names = Permission::orderBy('name')->pluck('name')->all();
        $version = fn (User $t) => app(EffectivePermissionService::class)->userVersion($t->fresh());

        foreach (['head_of_primary', 'deputy_lower_secondary', 'admin', 'super_admin'] as $role) {
            $actor = $this->staff($role, ['primary', 'lower_secondary']);
            $target = $this->staff('homeroom_teacher', ['primary']);

            foreach ($names as $permission) {
                $reason = PermissionRefusals::grant($actor, $target, $permission);
                $accepted = $this->accepts(fn () => (new GrantPermissionAction)->execute($actor, $target, $permission, 'A long enough reason', $version($target)));
                $this->assertSame($reason === null, $accepted, "{$role} giving {$permission}: text says ".($reason ?? 'allowed').', server '.($accepted ? 'allowed' : 'refused'));

                $reason = PermissionRefusals::revoke($actor, $target, $permission);
                $accepted = $this->accepts(fn () => (new RevokePermissionAction)->execute($actor, $target, $permission, 'A long enough reason', $version($target)));
                $this->assertSame($reason === null, $accepted, "{$role} taking away {$permission}: text says ".($reason ?? 'allowed').', server '.($accepted ? 'allowed' : 'refused'));
            }
        }
    }

    public function test_a_parent_account_and_a_super_admin_target_have_their_own_words(): void
    {
        $admin = $this->staff('admin');
        $parent = User::factory()->create();
        $parent->assignRole('parent');

        $this->assertSame(PermissionRefusals::PARENT, PermissionRefusals::grant($admin, $parent, 'students.view'));
        $this->assertSame(PermissionRefusals::SUPER_ADMIN_TARGET, PermissionRefusals::revoke($admin, $this->staff('super_admin'), 'students.view'));
    }

    public function test_the_panel_list_names_only_what_is_refused(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');

        $panel = PermissionRefusals::forPanel($head, $teacher, ['guardians.manage', 'terms.manage', 'roles.manage', 'students.leave.approve']);

        $this->assertSame(['terms.manage' => PermissionRefusals::NOT_HELD, 'roles.manage' => PermissionRefusals::PINNED, 'students.leave.approve' => PermissionRefusals::SENSITIVE], $panel['grant']);
        $this->assertSame(['roles.manage' => PermissionRefusals::PINNED, 'students.leave.approve' => PermissionRefusals::SENSITIVE], $panel['revoke']);
    }
}
