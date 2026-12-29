<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\StaffProfile;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Avatars: the lists tell the browser only whether a photo exists, never where the file is stored. */
class PersonPhotoFlagTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'secret-canary-photo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('private');
    }

    private function admin(): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create(['is_active' => true]);
        $user->assignRole('admin');

        return $user;
    }

    private function staffWithPhoto(string $name, bool $photo): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true]);
        StaffProfile::create(['user_id' => $user->id, 'photo_path' => $photo ? 'staff/'.self::SECRET.'.jpg' : null]);

        return $user;
    }

    public function test_search_flags_students_and_staff_with_a_photo_and_never_sends_a_path(): void
    {
        $with = Student::factory()->create(['first_name' => 'Zola', 'last_name' => 'Withphoto', 'photo_path' => 'students/'.self::SECRET.'.jpg']);
        $without = Student::factory()->create(['first_name' => 'Zane', 'last_name' => 'Nophoto', 'photo_path' => null]);
        $this->staffWithPhoto('Zelda Photoyes', true);
        $this->staffWithPhoto('Zed Photono', false);

        $response = $this->actingAs($this->admin())->getJson('/search?q=photo');
        $response->assertOk();
        $json = $response->json();

        $this->assertTrue(collect($json['students'])->firstWhere('id', $with->id)['has_photo']);
        $this->assertFalse(collect($json['students'])->firstWhere('id', $without->id)['has_photo']);
        $this->assertTrue(collect($json['staff'])->firstWhere('name', 'Zelda Photoyes')['has_photo']);
        $this->assertFalse(collect($json['staff'])->firstWhere('name', 'Zed Photono')['has_photo']);
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
    }

    public function test_class_details_flags_staff_photos_without_a_path(): void
    {
        $year = AcademicYear::query()->where('is_current', true)->first() ?? AcademicYear::factory()->create(['is_current' => true]);
        $section = Section::factory()->create();
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yearGroup->id]);
        $teacher = $this->staffWithPhoto('Hana Homeroom', true);
        $helper = $this->staffWithPhoto('Ali Assistant', false);
        ClassStaff::create(['class_id' => $class->id, 'user_id' => $teacher->id, 'role' => 'homeroom']);
        ClassStaff::create(['class_id' => $class->id, 'user_id' => $helper->id, 'role' => 'assistant']);
        Enrollment::create(['student_id' => Student::factory()->create()->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active', 'starts_on' => now()->toDateString()]);

        $viewer = $this->admin();
        foreach (['class_staff.view', 'classes.view'] as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $viewer->givePermissionTo(['class_staff.view', 'classes.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $response = $this->actingAs($viewer)->get(route('classes.show', $class));

        $response->assertInertia(fn ($page) => $page
            ->where('staff', fn ($staff) => collect($staff)->firstWhere('name', 'Hana Homeroom')['has_photo'] === true
                && collect($staff)->firstWhere('name', 'Ali Assistant')['has_photo'] === false));
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
    }

    public function test_staff_list_flags_photos_without_a_path(): void
    {
        $this->staffWithPhoto('Pia Photo', true);
        $this->staffWithPhoto('Nell None', false);

        $response = $this->actingAs($this->admin())->get(route('staff.index'));

        $response->assertInertia(fn ($page) => $page->where('staff.data', fn ($rows) => collect($rows)->firstWhere('name', 'Pia Photo')['has_photo'] === true
            && collect($rows)->firstWhere('name', 'Nell None')['has_photo'] === false));
    }
}
