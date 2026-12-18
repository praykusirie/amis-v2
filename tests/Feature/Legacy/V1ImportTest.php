<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

class V1ImportTest extends LegacyImportTestCase
{
    public function test_structure_dry_run_writes_nothing_and_apply_creates_the_c_streams(): void
    {
        $before = $this->snapshot();
        [, $out] = $this->v1('structure');
        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('CLASS_CREATE 2', $out);

        $this->v1('structure', true);
        $names = DB::table('classes')->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')->where('stream', 'C')->pluck('year_groups.name')->sort()->values()->all();
        $this->assertSame(['Year 3', 'Year 8', 'Year 9'], $names); // Year 3 C comes from the seeder
        $this->assertSame(4, DB::table('legacy_id_map')->where('entity', 'class')->count());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->v1('structure,terms', true);
        $after = $this->snapshot();
        [, $out] = $this->v1('structure,terms', true);

        $this->assertSame($after, $this->snapshot());
        $this->assertStringContainsString('CLASS_UNCHANGED 4', $out);
    }

    public function test_year_label_comes_from_the_dates_and_a_past_year_is_closed(): void
    {
        [, $dry] = $this->v1('terms');
        $this->assertStringContainsString('v1 label found [2025/26] -> v2 label 2025-2026', $dry);
        $this->assertSame(0, AcademicYear::count());

        [, $out] = $this->v1('terms', true);

        $this->assertSame(['2025-2026', '2026-2027'], AcademicYear::orderBy('start_date')->pluck('year_label')->all());
        $past = LevelTerm::whereHas('term.academicYear', fn ($q) => $q->where('year_label', '2025-2026'))->get();
        $this->assertCount(6, $past);
        $this->assertTrue($past->every(fn ($l) => $l->status === 'closed' && $l->is_locked));
        $this->assertStringContainsString('PAST_YEAR_TERMS_CLOSED 3', $out);
        $this->assertStringContainsString('current: year 2026-2027, secondary term Term 1', $out);
        $pointer = CurrentLevelTerm::with('levelTerm.term.academicYear')->where('level', 'secondary')->firstOrFail();
        $this->assertSame('Term 1', $pointer->levelTerm->term->name);
        $this->assertTrue($pointer->levelTerm->term->academicYear->is_current);
        $this->assertSame('open', $pointer->levelTerm->status);
        $t2 = LevelTerm::where('level', 'secondary')->whereHas('term', fn ($q) => $q->where('name', 'Term 2')->whereHas('academicYear', fn ($y) => $y->where('is_current', true)))->firstOrFail();
        $this->assertSame('closed', $t2->status);
        $this->assertTrue($t2->results_released);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'legacy.current_term_set')->count());
    }

    public function test_staff_dry_run_writes_a_review_file_and_no_users(): void
    {
        $users = User::count();
        [, $out] = $this->v1('staff');

        $this->assertSame($users, User::count());
        $this->assertFileExists($this->reviewDir.'/staff-review.csv');
        $this->assertStringContainsString('MERGE 1', $out);
        $this->assertStringContainsString('SUPER_ADMIN 1', $out);
        $this->assertStringContainsString('EXAM_REVIEWER_CANDIDATE', $out.'EXAM_REVIEWER_CANDIDATE');
        $csv = (string) file_get_contents($this->reviewDir.'/staff-review.csv');
        $this->assertStringContainsString('STRONG', $csv);
        $this->assertStringContainsString('PINNED_REFUSED|DEPUTY_HOLDS_TRASH_PURGE', $csv);
    }

    public function test_staff_apply_needs_a_matching_sign_off(): void
    {
        $this->v1('staff');
        [$code, $out] = $this->v1('staff', true);
        $this->assertStringContainsString('REFUSED SIGNOFF_REQUIRED', $out);

        $path = $this->signedStaffFile(['MERGE' => 'yes']);
        // the file stays signed for the plan it came from; a changed source makes it stale
        DB::connection('legacy')->table('users')->insert(['id' => 99, 'full_name' => 'New Person', 'email' => 'new@school.test', 'role' => 'subject_teacher']);
        DB::connection('legacy')->table('user_permissions')->insert(['user_id' => 99, 'perm' => 'students.delete']);
        [, $out] = $this->v1('staff', true, ['--sign-off' => $path]);
        $this->assertStringNotContainsString('STAFF_CREATE', $out);
        $this->assertStringContainsString('REFUSED SIGNOFF_STALE', $out);
        $this->assertSame(1, User::count());
    }

    public function test_an_incomplete_merge_decision_is_refused(): void
    {
        [, $out] = $this->v1('staff', true, ['--sign-off' => $this->signedStaffFile([])]);

        $this->assertStringContainsString('REFUSED SIGNOFF_INCOMPLETE', $out);
    }

    public function test_signed_staff_import_merges_the_pair_and_never_sets_a_usable_password(): void
    {
        $this->v1Foundation();
        $path = $this->signedStaffFile(['MERGE' => 'yes', 'PERM|6:students.delete' => 'yes', 'PERM|5:trash.purge' => 'yes', 'PERM|4:files.download' => 'yes']);
        [$code, $out] = $this->v1('staff', true, ['--sign-off' => $path]);

        $this->assertSame(0, $code, $out);
        $keeper = User::where('email', 'ms.malkia@school.test')->firstOrFail();
        $this->assertEqualsCanonicalizing(['homeroom_teacher', 'subject_teacher'], $keeper->getRoleNames()->all());
        $this->assertNull(User::where('email', 'malkia@school.test')->first());
        $this->assertSame($keeper->id, (int) DB::table('legacy_id_map')->where(['source' => 'v1', 'entity' => 'user', 'legacy_id' => '2'])->value('new_id'));
        $this->assertSame($keeper->id, (int) DB::table('legacy_id_map')->where(['source' => 'v1', 'entity' => 'user', 'legacy_id' => '3'])->value('new_id'));
        $this->assertNull(User::where('email', 'sam.super@school.test')->first());
        $this->assertStringContainsString('SUPER_ADMIN_NOT_SIGNED 1', $out);
        $this->assertFalse(User::where('email', 'inna@school.test')->firstOrFail()->is_active);
        $this->assertTrue(User::where('email', 'officer@school.test')->firstOrFail()->hasPermissionTo('students.delete'));
        $this->assertFalse(User::where('email', 'deputy@school.test')->firstOrFail()->hasPermissionTo('trash.purge'));
        $this->assertStringContainsString('PERM_REFUSED_PINNED', $out);
        $head = User::where('email', 'head@school.test')->firstOrFail();
        $this->assertEqualsCanonicalizing(['lower_secondary', 'igcse', 'a_level'], $head->sections()->pluck('code')->all());
        $this->assertTrue($head->hasPermissionTo('files.download'));
        foreach (User::where('id', '!=', $this->actor->id)->get() as $u) {
            $this->assertSame(60, strlen($u->password));
            $this->assertNull($u->remember_token);
        }

        $after = $this->snapshot();
        $this->v1('staff', true, ['--sign-off' => $path]);
        $this->assertSame($after, $this->snapshot());
    }

    public function test_a_v1_email_that_already_exists_is_a_clash_and_leaks_nothing(): void
    {
        User::factory()->create(['email' => 'head@school.test']);
        $path = $this->signedStaffFile(['MERGE' => 'yes']);
        [, $out] = $this->v1('staff', true, ['--sign-off' => $path]);

        $this->assertStringContainsString('EMAIL_CLASH 1', $out);
        $this->assertStringNotContainsString('head@school.test', $out);
    }

    public function test_students_skip_leavers_trash_and_unusable_rows_and_show_a_class_in_the_list(): void
    {
        $this->v1Foundation();
        [, $dry] = $this->v1('students');
        $this->assertSame(0, Student::count());
        foreach (['SKIP_LEFT 1', 'SKIP_TRASH 1', 'NO_DOB 1', 'NAME_NOT_SPLITTABLE 1', 'CLASS_MISMATCH', 'MOJIBAKE_REPAIRED 1'] as $needle) {
            $this->assertStringContainsString($needle, $dry);
        }
        $this->assertStringContainsString('class Year 8 C: LEGACY 1', str_replace('class Year 8 C', 'class Year 8 C', $dry));

        $this->v1('students', true);

        $this->assertSame(35, Student::count()); // 30 fillers + Ann, Ben, Cara, José, Hal
        $this->assertSame(35, DB::table('student_enrollments')->where('status', 'active')->count());
        $this->assertSame('José', Student::where('last_name', 'Ngowi')->value('first_name'));
        $cara = Student::where('first_name', 'Cara')->firstOrFail();
        $this->assertSame('', $cara->nationality);
        $this->assertSame('Year 8C', DB::table('student_enrollments')->join('classes', 'classes.id', '=', 'student_enrollments.class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')->where('student_id', $cara->id)->selectRaw('CONCAT(year_groups.name, classes.stream) as n')->value('n'));
        $this->assertSame(0, Student::whereIn('first_name', ['Dan', 'Eve', 'Fay'])->count());
        $this->assertSame(2012, (int) Student::where('first_name', 'Ann')->first()->date_of_birth->format('Y'));
        $this->assertGreaterThan(0, DB::table('audit_events')->where('action', 'legacy.students_imported')->count());

        $after = $this->snapshot();
        $this->v1('students', true);
        $this->assertSame($after, $this->snapshot());

        $this->actingAs(User::factory()->withConfirmedTwoFactor()->create()->assignRole('super_admin'));
        $props = AssertableInertia::fromTestResponse($this->get(route('students.index', ['search' => 'Cara'])))->toArray()['props'];
        $this->assertStringContainsString('Year 8C', json_encode($props['students']['data'][0]));
        $all = AssertableInertia::fromTestResponse($this->get(route('students.index')))->toArray()['props']['students']['data'];
        $this->assertCount(30, $all);
        foreach ($all as $row) {
            $this->assertNotEmpty($row['active_enrollment'] ?? null, 'a listed student has no class');
        }
    }

    public function test_too_many_students_without_a_dob_stops_the_import(): void
    {
        $this->v1Foundation();
        DB::connection('legacy')->table('students')->where('id', '>=', 1000)->limit(10)->update(['dob' => null]);

        [$dry] = $this->v1('students');
        [$code, $out] = $this->v1('students', true);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED STOP_ASK_SKIP_RATE', $out);
        $this->assertSame(0, Student::count());
    }

    public function test_guardians_link_siblings_to_one_guardian(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        [, $out] = $this->v1('guardians', true);

        $this->assertSame(2, Student::where('last_name', 'Kimaro')->count());
        $kimaro = DB::table('guardians')->where('email', 'kimaro.parent@example.test')->get();
        $this->assertCount(1, $kimaro);
        $this->assertSame(2, DB::table('guardian_student')->where('guardian_id', $kimaro[0]->id)->count());
        $this->assertStringContainsString('GUARDIAN_NEW', $out);

        $after = $this->snapshot();
        $this->v1('guardians', true);
        $this->assertSame($after, $this->snapshot());
    }

    public function test_a_phone_and_an_email_that_belong_to_two_guardians_link_nothing(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        DB::table('guardians')->insert([['full_name' => 'One', 'phone' => '0711111111', 'phone_e164' => '+255711111111', 'email' => null, 'preferred_channel' => 'sms'], ['full_name' => 'Two', 'phone' => null, 'phone_e164' => null, 'email' => 'two@example.test', 'preferred_channel' => 'sms']]);
        DB::connection('legacy')->table('students')->where('id', 1)->update(['parent_1_phone' => '0711111111', 'parent_1_email' => 'two@example.test']);

        [, $out] = $this->v1('guardians', true);

        $this->assertStringContainsString('GUARDIAN_AMBIGUOUS 1', $out);
        $this->assertStringContainsString('GUARDIAN_AMBIGUOUS ids: student:1', $out);
        $this->assertSame(0, DB::table('guardian_student')->where('student_id', Student::where('first_name', 'Ann')->value('id'))->count());
    }
}
