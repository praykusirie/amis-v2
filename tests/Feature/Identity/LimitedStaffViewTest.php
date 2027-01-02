<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Models\StaffProfile;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LimitedStaffViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** @param  string[]  $sections */
    private function staff(string $role, array $sections, string $name = 'Staff Member'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));
        StaffProfile::create([
            'user_id' => $user->id,
            'staff_number' => 'SN-'.$user->id,
            'phone' => '0700000000',
            'job_title' => 'Teacher',
            'emergency_contact_name' => 'Contact',
            'emergency_contact_phone' => '0711111111',
        ]);

        return $user;
    }

    /** @return array<string, array{string, string}> */
    public static function leaders(): array
    {
        return [
            'head_of_primary' => ['head_of_primary', 'primary'],
            'head_of_secondary' => ['head_of_secondary', 'igcse'],
            'deputy_lower_secondary' => ['deputy_lower_secondary', 'lower_secondary'],
            'deputy_upper_secondary' => ['deputy_upper_secondary', 'a_level'],
        ];
    }

    #[DataProvider('leaders')]
    public function test_leader_sees_a_reduced_read_only_view_of_own_section_staff(string $role, string $section): void
    {
        $leader = $this->staff($role, [$section]);
        $target = $this->staff('subject_teacher', [$section]);

        $this->actingAs($leader)->get(route('staff.show', $target))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use ($target) {
                $page->component('staff/show')
                    ->where('limited', true)
                    ->where('canManage', false)
                    // Heads and deputies may manage the extra permissions of people below them in their own sections (delegated roles P3).
                    ->where('canManageUserPermissions', true)
                    ->has('accessHistory')
                    ->has('userPermissionSources')
                    ->has('permissionCatalog')
                    ->has('permissionRefusals');

                $staff = $page->toArray()['props']['staff'];
                $this->assertSame(['id', 'name', 'roles', 'sections', 'staff_profile', 'has_photo'], array_keys($staff));
                $this->assertSame(['job_title' => 'Teacher'], $staff['staff_profile']);
                $this->assertSame($target->name, $staff['name']);
            });
    }

    #[DataProvider('leaders')]
    public function test_leader_list_holds_only_staff_overlapping_own_sections(string $role, string $section): void
    {
        $other = $section === 'primary' ? 'igcse' : 'primary';
        $leader = $this->staff($role, [$section], 'Aaa Leader');
        $this->staff('subject_teacher', [$section, $other], 'Bbb Overlap');
        $this->staff('subject_teacher', [$other], 'Ccc Outside');
        $this->staff('subject_teacher', [], 'Ddd Sectionless');

        $this->actingAs($leader)->get(route('staff.index'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $rows = $page->toArray()['props']['staff']['data'];

                $this->assertSame(['Aaa Leader', 'Bbb Overlap'], array_column($rows, 'name'));
                $this->assertArrayNotHasKey('email', $rows[0]);
                $this->assertArrayNotHasKey('phone', $rows[0]['staff_profile']);
            });
    }

    public function test_a_leader_gets_no_access_panel_for_a_colleague_at_their_own_level(): void
    {
        $head = $this->staff('head_of_primary', ['primary']);
        $colleague = $this->staff('head_of_secondary', ['primary']);

        $this->actingAs($head)->get(route('staff.show', $colleague))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canManageUserPermissions', false)
            ->missing('userPermissionSources')
            ->missing('permissionRefusals'));
    }

    public function test_leader_cannot_search_by_email(): void
    {
        $leader = $this->staff('head_of_primary', ['primary']);
        $target = $this->staff('subject_teacher', ['primary']);

        $this->actingAs($leader)->get(route('staff.index', ['search' => $target->email]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('staff.data', 0));
    }

    public function test_sectionless_leader_sees_no_staff(): void
    {
        $leader = $this->staff('head_of_primary', []);
        $target = $this->staff('subject_teacher', ['primary']);

        $this->actingAs($leader)->get(route('staff.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('staff.data', 0));
        $this->actingAs($leader)->get(route('staff.show', $target))->assertForbidden();
    }

    public function test_leader_cannot_open_out_of_section_staff(): void
    {
        $this->actingAs($this->staff('head_of_primary', ['primary']))
            ->get(route('staff.show', $this->staff('subject_teacher', ['igcse'])))
            ->assertForbidden();
    }

    public function test_limited_view_does_not_open_the_rest_of_the_staff_area(): void
    {
        $leader = $this->staff('head_of_primary', ['primary']);
        $target = $this->staff('subject_teacher', ['primary']);

        $this->actingAs($leader)->get(route('staff.edit', $target))->assertForbidden();
        $this->actingAs($leader)->get(route('staff.create'))->assertForbidden();
        $this->actingAs($leader)->post(route('staff.photo.update', $target))->assertForbidden();
        $this->actingAs($leader)->delete(route('staff.photo.destroy', $target))->assertForbidden();
    }

    public function test_a_leader_can_load_the_photo_of_own_section_staff_and_nobody_else_s(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('staff-photos/sample.jpg', 'fake-image-bytes');

        $leader = $this->staff('head_of_primary', ['primary']);
        $own = $this->staff('subject_teacher', ['primary']);
        $other = $this->staff('subject_teacher', ['igcse']);
        $admin = $this->staff('super_admin', ['primary']);
        $teacher = $this->staff('homeroom_teacher', ['primary']);

        foreach ([$own, $other, $admin] as $member) {
            $member->staffProfile->update(['photo_path' => 'staff-photos/sample.jpg']);
        }

        $this->actingAs($leader)->get(route('staff.photo', $own))->assertOk();
        $this->actingAs($leader)->get(route('staff.photo', $other))->assertForbidden();
        $this->actingAs($leader)->get(route('staff.photo', $admin))->assertForbidden();
        $this->actingAs($teacher)->get(route('staff.photo', $own))->assertForbidden();
    }

    public function test_teacher_without_the_permission_cannot_open_the_staff_area(): void
    {
        $teacher = $this->staff('homeroom_teacher', ['primary']);

        $this->actingAs($teacher)->get(route('staff.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('staff.show', $this->staff('subject_teacher', ['primary'])))->assertForbidden();
    }
}
