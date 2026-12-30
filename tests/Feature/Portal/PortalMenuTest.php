<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The parent menu is a fixed list of portal routes. It never borrows the staff menu, search or role logic. */
class PortalMenuTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const FILES = [
        'resources/js/config/portal-menu.ts', 'resources/js/layouts/portal-layout.tsx',
        'resources/js/components/portal/portal-sidebar.tsx', 'resources/js/components/portal/portal-header.tsx',
    ];

    /** @return list<string> every route name a portal menu file points at */
    private function routeNames(): array
    {
        $names = [];
        foreach (self::FILES as $file) {
            preg_match_all("/(?:routeName: |route\()'([a-z.\-]+)'/", (string) file_get_contents(base_path($file)), $m);
            $names = [...$names, ...$m[1]];
        }

        return array_values(array_unique($names));
    }

    public function test_every_portal_menu_item_points_at_a_registered_portal_route(): void
    {
        $names = $this->routeNames();

        $this->assertGreaterThanOrEqual(9, count($names));
        foreach ($names as $name) {
            $this->assertStringStartsWith('portal.', $name);
            $this->assertTrue(Route::has($name), "{$name} is not a registered route");
        }
    }

    public function test_the_portal_frame_uses_none_of_the_staff_menu_parts(): void
    {
        foreach (self::FILES as $file) {
            $code = (string) file_get_contents(base_path($file));
            foreach (['config/navigation', 'app-sidebar', 'NavMain', 'nav-search', 'filter-nav', 'global-search', 'filterNav', 'AppSidebar', 'NavSearch', 'GlobalSearch', 'auth.abilities'] as $staffPart) {
                $this->assertStringNotContainsString($staffPart, $code, "{$file} uses {$staffPart}");
            }
        }
    }

    private function guardianOf(Student $child, string $role): User
    {
        $user = $this->makeUser($role);
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);

        return $user;
    }

    public function test_the_frame_flags_in_both_directions_for_a_parent_and_for_a_staff_member_who_is_also_a_guardian(): void
    {
        $this->worldSetUp();
        $child = $this->enrolStudent($this->classOf('Year 10'));
        $parent = $this->guardianOf($child, 'parent');
        $staff = $this->guardianOf($child, 'subject_teacher');

        $asParent = $this->actingAs($parent)->get(route('portal.child', $child->id))->assertOk()->viewData('page')['props'];
        $this->assertTrue($asParent['auth']['portal_only']);
        $this->assertIsString($asParent['portalSchool']);

        $portal = $this->actingAs($staff)->get(route('portal.child', $child->id))->assertOk()->viewData('page')['props'];
        $this->assertFalse($portal['auth']['portal_only']);
        $this->assertIsString($portal['portalSchool']);

        $staffPage = $this->actingAs($staff)->get(route('dashboard'))->assertOk()->viewData('page');
        $this->assertSame('dashboard', $staffPage['component']);
        $this->assertFalse($staffPage['props']['auth']['portal_only']);
        $this->assertNull($staffPage['props']['portalSchool']);

        $this->actingAs($parent)->get(route('students.index'))->assertForbidden();
    }
}
