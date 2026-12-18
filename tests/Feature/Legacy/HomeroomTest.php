<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** [13b B3] homeroom and assistants, v1 and primary. */
class HomeroomTest extends TeachingTestCase
{
    private function v1Homeroom(array $rows, array $cache = []): void
    {
        $this->teachingFixture();
        foreach ($rows as [$t, $c]) {
            LegacyFixture::insert('homeroom_assignments', ['teacher_id' => $t, 'class_id' => $c]);
        }
        foreach ($cache as $class => $t) {
            DB::connection('legacy')->table('classes')->where('id', $class)->update(['homeroom_teacher_id' => $t]);
        }
        $this->v1Foundation();
        $this->v1('staff', true, ['--sign-off' => $this->signedStaffFile(['MERGE' => 'yes'])]);
    }

    public function test_two_homeroom_teachers_wait_for_the_decision_and_the_other_gets_no_row_and_no_assistant(): void
    {
        $this->v1Homeroom([[2, 1], [8, 4], [11, 4], [11, 5]], [1 => 3, 4 => 8]);
        $before = $this->full();

        [, $dry] = $this->v1('homeroom');
        $this->assertSame($before, $this->full());
        $this->assertStringContainsString('HOMEROOM_HELD_FOR_DECISION 1', $dry);
        $this->assertStringContainsString('review: HCONF 1', $dry);
        $this->assertStringContainsString('hconf-c4', file_get_contents($this->reviewDir.'/v1-homeroom-review.csv'));

        [, $none] = $this->v1('homeroom', true, ['--sign-off' => $this->sign('v1-homeroom-review.csv', [])]);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE HCONF 1 [hconf-c4]', $none);
        [, $bad] = $this->v1('homeroom', true, ['--sign-off' => $this->sign('v1-homeroom-review.csv', ['HCONF' => '99'])]);
        $this->assertStringContainsString('REFUSED', $bad);
        $this->assertSame($before, $this->full());

        $this->v1('homeroom', true, ['--sign-off' => $this->sign('v1-homeroom-review.csv', ['hconf-c4' => '8'])]);

        $rows = ClassStaff::all();
        $this->assertSame(['homeroom'], $rows->pluck('role')->unique()->values()->all(), 'v1 has no assistants');
        $this->assertSame(3, $rows->count(), 'class 1 (merged duplicate counted once), class 4 kept teacher, class 5 (cache NULL)');
        $this->assertSame(1, $rows->where('user_id', $this->userId('notinprimary@school.test'))->count());
        $this->assertSame(1, $rows->where('user_id', $this->userId('roy.tenth@school.test'))->count(), 'Roy keeps class 5 only; class 4 loser has no row');
    }

    public function test_none_as_the_decision_leaves_the_class_without_a_homeroom_teacher(): void
    {
        $this->v1Homeroom([[8, 4], [11, 4]]);
        $this->v1('homeroom');

        $this->v1('homeroom', true, ['--sign-off' => $this->sign('v1-homeroom-review.csv', ['hconf-c4' => 'none'])]);

        $this->assertSame(1, ClassStaff::count(), 'only class 1 from the other fixture row; class 4 has no homeroom');
        $this->assertSame(0, ClassStaff::whereIn('user_id', [$this->userId('notinprimary@school.test'), $this->userId('roy.tenth@school.test')])->count());
    }

    public function test_a_cache_that_disagrees_with_the_row_is_held_and_a_null_cache_is_information_only(): void
    {
        $this->v1Homeroom([[8, 4], [11, 5]], [4 => 11]);

        [, $out] = $this->v1('homeroom', true);

        $this->assertStringContainsString('HOMEROOM_MISMATCH_HELD 1', $out);
        $this->assertStringContainsString('HOMEROOM_MISMATCH 2', $out, 'classes 1 and 5 have a NULL cache');
        $this->assertSame(2, ClassStaff::count());
    }

    public function test_a_teacher_cannot_be_homeroom_of_two_classes_and_the_second_is_held(): void
    {
        $this->v1Homeroom([[3, 1], [3, 4]]);

        [, $out] = $this->v1('homeroom', true);

        $this->assertStringContainsString('HOMEROOM_USER_TAKEN 1', $out);
        $this->assertSame(1, ClassStaff::count());
    }

    public function test_the_rerun_is_quiet_and_a_homeroom_made_in_the_app_is_not_replaced(): void
    {
        $this->v1Homeroom([[8, 4], [3, 1]], [4 => 8, 1 => 3]);
        $this->v1('homeroom', true);
        $after = $this->full();
        Carbon::setTestNow('2026-12-21 10:00:00');

        [, $out] = $this->v1('homeroom', true);

        $this->assertStringContainsString('STAFF_ROW_UNCHANGED 2', $out);
        $this->assertSame($after, $this->full());
        Carbon::setTestNow();
    }

    public function test_primary_staff_tab_wins_assistants_come_only_from_it_and_conflicts_are_held(): void
    {
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Staff'] = [$tabs['Staff'][0],
            ['alice@school.test', 'Ms. Alice Teacher', 'FALSE', 'TRUE', 'Year 1A', '', 'FALSE', 'TRUE'],
            ['amy@school.test', 'Amy Aide', 'FALSE', 'FALSE', '', 'Year 1A', 'FALSE', 'TRUE'],
            ['bea@school.test', 'Bea Two', 'FALSE', 'TRUE', 'Year 2A', '', 'FALSE', 'TRUE'],
            ['cy@school.test', 'Cy Two', 'FALSE', 'TRUE', 'Year 2A', '', 'FALSE', 'TRUE'],
            ['dee@school.test', 'Dee Multi', 'FALSE', 'TRUE', 'Year 1A, Year 2A', '', 'FALSE', 'TRUE']];
        LegacyFixture::workbook($this->xlsx, $tabs);
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
        $this->primary('staff', true);
        $before = $this->full();

        [, $dry] = $this->primary('homeroom');
        $this->assertSame($before, $this->full());
        [, $out] = $this->primary('homeroom', true);

        $this->assertStringContainsString('CLASSES_TAB_HOMEROOM_BLANK 1', $out);
        $this->assertStringContainsString('HOMEROOM_CONFLICT 1', $out);
        $this->assertStringContainsString('CLASSNAME_MULTI 1', $out);
        $this->assertEqualsCanonicalizing(['assistant', 'homeroom'], ClassStaff::pluck('role')->all());
        $this->assertSame($this->userId('amy@school.test'), (int) ClassStaff::where('role', 'assistant')->value('user_id'));

        $after = $this->full();
        Carbon::setTestNow('2026-12-21 10:00:00');
        [, $again] = $this->primary('homeroom', true);
        $this->assertStringContainsString('STAFF_ROW_UNCHANGED 2', $again);
        $this->assertSame($after, $this->full());
        Carbon::setTestNow();
    }

    public function test_a_homeroom_made_in_the_app_is_kept_and_the_source_row_is_held(): void
    {
        $this->v1Homeroom([[8, 4]], [4 => 8]);
        $appTeacher = User::factory()->create();
        $appTeacher->assignRole('homeroom_teacher');
        $classId = (int) DB::table('legacy_id_map')->where('source', 'v1')->where('entity', 'class')->where('legacy_id', '4')->value('new_id');
        ClassStaff::create(['class_id' => $classId, 'user_id' => $appTeacher->id, 'role' => 'homeroom']);

        [, $out] = $this->v1('homeroom', true);

        $this->assertStringContainsString('HOMEROOM_CLASS_TAKEN 1', $out);
        $this->assertSame($appTeacher->id, (int) ClassStaff::where('class_id', $classId)->where('role', 'homeroom')->value('user_id'));
    }

    public function test_two_homeroom_rows_with_one_teacher_not_imported_are_held_not_guessed(): void
    {
        $this->v1Homeroom([[8, 4], [99, 4]], [4 => 8]);

        [, $out] = $this->v1('homeroom', true);

        $this->assertStringContainsString('HOMEROOM_PARTNER_NOT_IMPORTED 1', $out);
        $this->assertSame(0, ClassStaff::whereIn('user_id', [$this->userId('notinprimary@school.test')])->count());
    }
}
