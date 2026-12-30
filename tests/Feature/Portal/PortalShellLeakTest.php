<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The portal frame shares no staff menu data with a parent-only account, and shows the term of the selected child's level only. */
class PortalShellLeakTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    /** @param  list<Student>  $children */
    private function parentOf(array $children, string $role = 'parent'): User
    {
        $user = $this->makeUser($role);
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        foreach ($children as $child) {
            DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        }

        return $user;
    }

    /** @return list<string> */
    private function keysOf(mixed $value): array
    {
        $keys = [];
        foreach (is_array($value) ? $value : [] as $k => $v) {
            $keys = [...$keys, ...(is_string($k) ? [$k] : []), ...$this->keysOf($v)];
        }

        return $keys;
    }

    /** @return array<string, string> page name => url, for one child */
    private function pages(int $childId): array
    {
        $names = ['portal.child', 'portal.child.reports', 'portal.child.results', 'portal.child.attendance', 'portal.child.homework', 'portal.child.exams', 'portal.child.fees', 'portal.child.notices'];

        return ['portal.home' => route('portal.home')] + array_combine($names, array_map(fn (string $n) => route($n, $childId), $names));
    }

    public function test_every_portal_page_gives_a_parent_only_account_no_staff_menu_data_and_no_other_childs_data(): void
    {
        [$mine, $sibling, $other] = [$this->enrolStudent($this->classOf('Year 3')), $this->enrolStudent($this->classOf('Year 10')), $this->enrolStudent($this->classOf('Year 10'))];
        $parent = $this->parentOf([$mine, $sibling]);

        foreach ($this->pages($mine->id) as $name => $url) {
            $props = $this->actingAs($parent)->get($url)->assertOk()->viewData('page')['props'];

            $this->assertSame([], $props['navigation']['denied'], "{$name}: navigation.denied");
            $this->assertSame([], $props['auth']['abilities'], "{$name}: abilities");
            $this->assertSame([], array_values(array_intersect(['permissions', 'search', 'staff', 'staffCounts', 'counts', 'roles'], $this->keysOf($props))), "{$name}: staff keys");
            $this->assertStringNotContainsString((string) $other->first_name, json_encode($props, JSON_THROW_ON_ERROR), "{$name}: another family's child");
            $this->assertIsString($props['portalSchool'], "{$name}: school name");
        }
    }

    public function test_the_term_text_is_the_selected_childs_level_only_and_the_family_overview_shows_the_levels_of_its_own_children(): void
    {
        [$primary, $secondary] = [$this->enrolStudent($this->classOf('Year 3')), $this->enrolStudent($this->classOf('Year 10'))];
        $levels = fn (User $u, string $url) => array_column($this->actingAs($u)->get($url)->viewData('page')['props']['schoolTerms'], 'level');

        $both = $this->parentOf([$primary, $secondary]);
        $this->assertSame(['primary'], $levels($both, route('portal.child', $primary->id)));
        $this->assertSame(['secondary'], $levels($both, route('portal.child', $secondary->id)));
        $this->assertEqualsCanonicalizing(['primary', 'secondary'], $levels($both, route('portal.home')));

        $onlyPrimary = $this->parentOf([$this->enrolStudent($this->classOf('Year 3'))]);
        $this->assertSame(['primary'], $levels($onlyPrimary, route('portal.home')));
    }

    public function test_a_staff_member_who_is_also_a_guardian_keeps_the_staff_menu_data(): void
    {
        $child = $this->enrolStudent($this->classOf('Year 10'));
        $staff = $this->parentOf([$child], 'subject_teacher');

        $props = $this->actingAs($staff)->get(route('dashboard'))->assertOk()->viewData('page')['props'];

        $this->assertEqualsCanonicalizing(['primary', 'secondary'], array_column($props['schoolTerms'], 'level'));
        $this->assertNotEmpty($props['navigation']['denied']);
        $this->assertNull($props['portalSchool']);
    }
}
