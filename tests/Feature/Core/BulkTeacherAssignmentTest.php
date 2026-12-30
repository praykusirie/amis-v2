<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * One teacher, several classes and subjects in one save (the owner's real cases): Maths in 7A and 7B with ICT in
 * 9A and 9B; Science in 3A and 3B with GP in 4A and French in 1A and 1B; and a teacher who teaches on both sides.
 */
class BulkTeacherAssignmentTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, SchoolClass|Subject|Section|AcademicYear|User> */
    private array $w = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->buildWorld();
    }

    private function buildWorld(): void
    {
        $this->w['secondary'] = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
        $this->w['primary'] = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $this->w['year'] = AcademicYear::factory()->create(['is_current' => true]);

        foreach (['Year 7' => 'secondary', 'Year 9' => 'secondary', 'Year 1' => 'primary', 'Year 3' => 'primary', 'Year 4' => 'primary'] as $name => $section) {
            $yg = YearGroup::factory()->create(['section_id' => $this->w[$section]->id, 'name' => $name]);
            foreach (['A', 'B'] as $stream) {
                $this->w[$name.$stream] = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => $stream]);
            }
        }

        foreach (['Mathematics', 'ICT'] as $name) {
            $this->w[$name] = Subject::factory()->create(['section_id' => $this->w['secondary']->id, 'name' => $name]);
        }
        foreach (['Science', 'French', 'Global Perspectives'] as $name) {
            $this->w[$name] = Subject::factory()->create(['section_id' => $this->w['primary']->id, 'name' => $name]);
        }

        $this->w['teacher'] = $this->teacher();
    }

    private function teacher(): User
    {
        Permission::firstOrCreate(['name' => 'results.save']);
        $role = Role::firstOrCreate(['name' => 'subject_teacher']);
        $role->givePermissionTo('results.save');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** @param  list<string>  $sections */
    private function actor(array $sections, bool $admin = false, string $adminRole = 'admin'): User
    {
        Permission::firstOrCreate(['name' => 'teaching_load.manage']);
        // An admin holds role-assigning permissions, so the account needs confirmed two-factor to reach any page.
        $user = $admin ? User::factory()->withConfirmedTwoFactor()->create(['is_active' => true]) : User::factory()->create(['is_active' => true]);
        if ($admin) {
            $user->assignRole(Role::firstOrCreate(['name' => $adminRole]));
        }
        $user->givePermissionTo('teaching_load.manage');
        foreach ($sections as $s) {
            $user->sections()->attach($this->w[$s]->id);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** @param  list<array{0: string, 1: string}>  $pairs  [class key, subject key] */
    private function saveBulk(User $actor, array $pairs, ?User $teacher = null)
    {
        return $this->actingAs($actor)->post(route('teacher-assignments.bulk'), [
            'user_id' => ($teacher ?? $this->w['teacher'])->id,
            'academic_year_id' => $this->w['year']->id,
            'pairs' => array_map(fn (array $p) => ['class_id' => $this->w[$p[0]]->id, 'subject_id' => $this->w[$p[1]]->id], $pairs),
        ]);
    }

    private function has(string $class, string $subject): bool
    {
        return TeacherAssignment::where([
            'user_id' => $this->w['teacher']->id,
            'class_id' => $this->w[$class]->id,
            'subject_id' => $this->w[$subject]->id,
            'academic_year_id' => $this->w['year']->id,
        ])->exists();
    }

    private const SECONDARY_CASE = [['Year 7A', 'Mathematics'], ['Year 7B', 'Mathematics'], ['Year 9A', 'ICT'], ['Year 9B', 'ICT']];

    private const PRIMARY_CASE = [['Year 3A', 'Science'], ['Year 3B', 'Science'], ['Year 4A', 'Global Perspectives'], ['Year 1A', 'French'], ['Year 1B', 'French']];

    public function test_secondary_teacher_gets_exactly_the_four_pairs(): void
    {
        $this->saveBulk($this->actor(['secondary']), self::SECONDARY_CASE)->assertRedirect()->assertSessionHas('message');

        $this->assertSame(4, TeacherAssignment::count());
        $this->assertTrue($this->has('Year 7A', 'Mathematics') && $this->has('Year 7B', 'Mathematics'));
        $this->assertTrue($this->has('Year 9A', 'ICT') && $this->has('Year 9B', 'ICT'));
        $this->assertFalse($this->has('Year 9A', 'Mathematics'), 'no Maths in 9A');
        $this->assertFalse($this->has('Year 7A', 'ICT'), 'no ICT in 7A');
    }

    public function test_primary_teacher_gets_exactly_the_five_pairs(): void
    {
        $this->saveBulk($this->actor(['primary']), self::PRIMARY_CASE)->assertSessionHas('message');

        $this->assertSame(5, TeacherAssignment::count());
        $this->assertTrue($this->has('Year 4A', 'Global Perspectives'));
        $this->assertFalse($this->has('Year 4B', 'Global Perspectives'));
        $this->assertFalse($this->has('Year 3A', 'French'));
    }

    public function test_admin_saves_a_teacher_of_both_sides_in_one_go(): void
    {
        $this->saveBulk($this->actor([], admin: true), [...self::SECONDARY_CASE, ...self::PRIMARY_CASE])->assertSessionHas('message');

        $this->assertSame(9, TeacherAssignment::count());
    }

    public function test_super_admin_saves_a_teacher_of_both_sides_in_one_go(): void
    {
        $this->saveBulk($this->actor([], admin: true, adminRole: 'super_admin'), [...self::SECONDARY_CASE, ...self::PRIMARY_CASE])->assertSessionHas('message');

        $this->assertSame(9, TeacherAssignment::count());
    }

    public function test_the_assign_by_teacher_pop_up_lists_classes_of_both_sides_even_when_the_overview_is_filtered(): void
    {
        TeacherAssignment::create([
            'user_id' => $this->w['teacher']->id,
            'class_id' => $this->w['Year 7A']->id,
            'subject_id' => $this->w['Mathematics']->id,
            'academic_year_id' => $this->w['year']->id,
        ]);

        $this->actingAs($this->actor([], admin: true))
            ->get('/teacher-assignments?section_id='.$this->w['primary']->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('teaching/teacher-assignments/overview')
                ->has('classes', 6)
                ->has('assignByTeacher.classes', 10)
                ->where('assignByTeacher.academicYear.id', $this->w['year']->id)
                ->has('assignByTeacher.subjects', 5)
                ->has('assignByTeacher.existing', 1)
                ->where('assignByTeacher.existing.0', [$this->w['teacher']->id, $this->w['Year 7A']->id, $this->w['Mathematics']->id]));
    }

    public function test_a_head_only_gets_the_classes_and_subjects_of_their_own_sections_in_the_pop_up(): void
    {
        $this->actingAs($this->actor(['primary']))
            ->get('/teacher-assignments')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignByTeacher.classes', 6)
                ->has('assignByTeacher.subjects', 3)
                ->where('assignByTeacher.subjects.0.section_id', $this->w['primary']->id));
    }

    public function test_head_of_primary_alone_cannot_save_a_secondary_pair_and_nothing_is_saved(): void
    {
        $response = $this->saveBulk($this->actor(['primary']), [...self::PRIMARY_CASE, ['Year 7A', 'Mathematics']]);

        $response->assertSessionHasErrors('assignment');
        $this->assertStringContainsString('Mathematics', session('errors')->first('assignment'));
        $this->assertStringContainsString('Year 7', session('errors')->first('assignment'));
        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_one_allowed_and_one_refused_pair_saves_nothing(): void
    {
        $this->saveBulk($this->actor(['secondary']), [['Year 7A', 'Mathematics'], ['Year 3A', 'Science']])
            ->assertSessionHasErrors('assignment');

        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_a_subject_from_another_section_refuses_the_whole_save(): void
    {
        $this->saveBulk($this->actor([], admin: true), [['Year 7A', 'Mathematics'], ['Year 7B', 'French']])
            ->assertSessionHasErrors('assignment');

        $this->assertStringContainsString('different sections', session('errors')->first('assignment'));
        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_pairs_that_already_exist_are_skipped_and_counted(): void
    {
        $actor = $this->actor(['secondary']);
        $this->saveBulk($actor, [['Year 7A', 'Mathematics']]);
        $this->saveBulk($actor, self::SECONDARY_CASE)->assertSessionHas('message', '3 added, 1 already existed.');

        $this->assertSame(4, TeacherAssignment::count());
    }

    public function test_the_same_pair_twice_in_one_request_is_saved_once(): void
    {
        $this->saveBulk($this->actor(['secondary']), [['Year 7A', 'Mathematics'], ['Year 7A', 'Mathematics']])
            ->assertSessionHas('message', '1 added, 0 already existed.');

        $this->assertSame(1, TeacherAssignment::count());
    }

    public function test_a_save_that_loses_the_unique_key_race_counts_as_already_existed_not_an_error(): void
    {
        $other = $this->w['teacher'];
        $year = $this->w['year'];
        $class = $this->w['Year 7A'];
        $subject = $this->w['Mathematics'];
        $raced = false;
        // Another admin saves the same pair between our check and our insert.
        TeacherAssignment::creating(function (TeacherAssignment $row) use (&$raced, $other, $year, $class, $subject): void {
            if (! $raced && $row->class_id === $class->id) {
                $raced = true;
                DB::table('teacher_assignments')->insert([
                    'user_id' => $other->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
                    'academic_year_id' => $year->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->saveBulk($this->actor(['secondary']), self::SECONDARY_CASE)
            ->assertRedirect()
            ->assertSessionHas('message', '3 added, 1 already existed.');

        // The other admin's row lives in the same test transaction, so the failed insert's savepoint rolls it back:
        // what matters is that the three other pairs were saved and the lost race was counted, not raised.
        $this->assertSame(3, TeacherAssignment::count());
        $this->assertTrue($this->has('Year 7B', 'Mathematics') && $this->has('Year 9A', 'ICT') && $this->has('Year 9B', 'ICT'));
    }

    public function test_every_created_row_has_one_audit_row_with_ids_only(): void
    {
        $this->saveBulk($this->actor(['secondary']), self::SECONDARY_CASE);

        $events = AuditEvent::where('action', 'teacher_assignment.created')->get();
        $this->assertCount(4, $events);
        $this->assertSame(
            ['academic_year_id', 'class_id', 'subject_id', 'user_id'],
            collect($events->first()->after_json)->keys()->sort()->values()->all(),
        );
    }

    public function test_a_new_assignment_gives_marks_entry_for_exactly_those_pairs(): void
    {
        $this->saveBulk($this->actor(['secondary']), self::SECONDARY_CASE);

        $access = new MarkAccess($this->w['teacher'], $this->w['year']->id);
        $load = fn (string $key) => $this->w[$key]->load('yearGroup.section');

        foreach (self::SECONDARY_CASE as [$class, $subject]) {
            $this->assertTrue($access->canEnter($load($class), $this->w[$subject]), "$subject in $class");
        }
        $this->assertFalse($access->canEnter($load('Year 9A'), $this->w['Mathematics']));
        $this->assertFalse($access->canEnter($load('Year 7A'), $this->w['ICT']));
        $this->assertFalse($access->canEnter($load('Year 7A'), $this->w['Science']));
    }

    public function test_inactive_teacher_is_refused_and_nothing_is_saved(): void
    {
        $this->w['teacher']->update(['is_active' => false]);

        $this->saveBulk($this->actor(['secondary']), self::SECONDARY_CASE)->assertSessionHasErrors('assignment');

        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_user_without_teaching_load_manage_is_forbidden(): void
    {
        $this->saveBulk(User::factory()->create(['is_active' => true]), self::SECONDARY_CASE)->assertForbidden();

        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_more_than_200_pairs_are_refused(): void
    {
        $pair = ['class_id' => $this->w['Year 7A']->id, 'subject_id' => $this->w['Mathematics']->id];

        $this->actingAs($this->actor(['secondary']))->post(route('teacher-assignments.bulk'), [
            'user_id' => $this->w['teacher']->id,
            'academic_year_id' => $this->w['year']->id,
            'pairs' => array_fill(0, 201, $pair),
        ])->assertSessionHasErrors('pairs');

        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_an_empty_list_is_refused(): void
    {
        $this->saveBulk($this->actor(['secondary']), [])->assertSessionHasErrors('pairs');
    }
}
