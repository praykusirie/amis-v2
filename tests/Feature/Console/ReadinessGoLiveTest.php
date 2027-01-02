<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** readiness:go-live: a passing and a failing case for each check, and proof that it is read-only and prints no personal data. */
class ReadinessGoLiveTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        // The factory dates are random: give the current term real ones, and one assessment scheme link per level.
        Term::query()->update(['start_date' => $this->today()->subWeek()->toDateString(), 'end_date' => $this->today()->addMonths(2)->toDateString()]);
        CurrentLevelTerm::all()->each(fn (CurrentLevelTerm $c) => LevelTermScheme::factory()->create(['level_term_id' => $c->level_term_id, 'year_group_id' => YearGroup::first()->id, 'scheme_version_id' => SchemeVersion::first()->id]));
    }

    private function today(): Carbon
    {
        return Carbon::now('Africa/Dar_es_Salaam')->startOfDay();
    }

    private function run_(): string
    {
        Artisan::call('readiness:go-live', [], $buffer = new BufferedOutput);

        return $buffer->fetch();
    }

    public function test_a_ready_school_has_no_fail_line(): void
    {
        $this->seed(ReportingSeeder::class);
        Setting::updateOrCreate(['key' => 'reports.school_name'], ['value' => 'Test School']);
        Setting::updateOrCreate(['key' => 'reports.school_motto'], ['value' => 'Test motto']);

        $this->artisan('readiness:go-live')->doesntExpectOutputToContain('FAIL')->assertSuccessful();
    }

    public function test_pending_migrations_fail(): void
    {
        $this->assertStringContainsString('OK    all ', $this->run_());
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();

        $this->assertStringContainsString('FAIL  1 migration(s) not applied', $this->run_());
    }

    public function test_a_missing_current_term_or_two_current_years_fail(): void
    {
        $this->assertStringContainsString('OK    primary: current term Term 1', $this->run_());
        $this->assertStringContainsString('OK    one current academic year', $this->run_());

        CurrentLevelTerm::where('level', 'primary')->delete();
        AcademicYear::factory()->create(['is_current' => true]);
        $out = $this->run_();

        $this->assertStringContainsString('FAIL  no current term set for primary', $out);
        $this->assertStringContainsString('FAIL  2 current academic years', $out);
        $this->artisan('readiness:go-live')->assertFailed();
    }

    public function test_a_current_term_that_is_over_or_closed_fails(): void
    {
        $this->assertStringContainsString('OK    secondary: current term Term 1', $this->run_());

        Term::query()->update(['end_date' => $this->today()->subDay()->toDateString()]);
        $out = $this->run_();
        $this->assertStringContainsString('FAIL  primary: current term Term 1', $out);
        $this->assertStringContainsString('switch to the new term', $out);

        Term::query()->update(['end_date' => $this->today()->addMonth()->toDateString()]);
        DB::table('level_terms')->where('level', 'secondary')->update(['status' => 'closed']);
        $this->assertStringContainsString('FAIL  secondary: current term Term 1', $this->run_());
    }

    public function test_a_term_that_starts_tomorrow_is_fine_but_one_a_month_away_warns(): void
    {
        Term::query()->update(['start_date' => $this->today()->addDay()->toDateString()]);
        $this->assertStringContainsString('OK    primary: current term Term 1', $this->run_());

        Term::query()->update(['start_date' => $this->today()->addDays(30)->toDateString()]);
        $this->assertStringContainsString('WARN  primary: current term Term 1', $this->run_());
    }

    public function test_a_current_term_without_assessment_scheme_links_fails(): void
    {
        $this->assertStringContainsString('OK    primary: 1 assessment scheme link(s)', $this->run_());
        LevelTermScheme::query()->delete();

        $this->assertStringContainsString('FAIL  primary: no assessment scheme linked', $this->run_());
    }

    public function test_classes_without_a_teacher_assignment_are_counted(): void
    {
        $keep = $this->classOf('Year 10');
        SchoolClass::where('id', '!=', $keep->id)->update(['is_active' => false]);
        $this->assertStringContainsString('WARN  1 of 1 active classes have no teacher', $this->run_());

        $this->assignTeacher($this->makeUser('subject_teacher', 'igcse'), $keep, $this->makeSubject('Physics'));

        $this->assertStringContainsString('OK    0 of 1 active classes have no teacher', $this->run_());
    }

    public function test_homeroom_teachers_without_an_assignment_are_counted(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $this->classOf('Year 10'));
        $this->assertStringContainsString('WARN  1 secondary homeroom teacher(s) have no subject assignment', $this->run_());

        $this->assignTeacher($teacher, $this->classOf('Year 10'), $this->makeSubject('Physics'));

        $this->assertStringContainsString('OK    0 secondary homeroom teacher(s)', $this->run_());
    }

    public function test_active_accounts_without_a_role_are_counted(): void
    {
        $this->assertStringContainsString('OK    0 active account(s) have no role', $this->run_());
        User::factory()->create();
        User::factory()->create(['is_active' => false]);

        $this->assertStringContainsString('WARN  1 active account(s) have no role', $this->run_());
    }

    public function test_heads_deputies_and_print_coordinators_need_a_section(): void
    {
        $this->makeUser('head_of_primary');
        $this->makeUser('deputy_lower_secondary');
        $this->makeUser('print_coordinator');
        $out = $this->run_();
        $this->assertStringContainsString('WARN  2 active heads and deputies account(s) have no section', $out);
        $this->assertStringContainsString('WARN  1 active print coordinators account(s) have no section', $out);

        User::query()->each(fn (User $u) => $u->sections()->sync([Section::first()->id]));
        $out = $this->run_();

        $this->assertStringContainsString('OK    0 active heads and deputies account(s)', $out);
        $this->assertStringContainsString('OK    0 active print coordinators account(s)', $out);
    }

    public function test_demo_accounts_warn(): void
    {
        $this->assertStringContainsString('OK    0 demo account(s)', $this->run_());
        User::factory()->create(['email' => 'one@example.test']);

        $this->assertStringContainsString('WARN  1 demo account(s)', $this->run_());
    }

    public function test_every_role_needs_its_settings_row(): void
    {
        $this->assertStringContainsString('OK    0 role(s) have no role_settings row', $this->run_());
        DB::table('role_settings')->where('role_id', Role::findByName('accountant')->id)->delete();

        $this->assertStringContainsString('FAIL  1 role(s) have no role_settings row', $this->run_());
    }

    public function test_roles_outside_the_built_in_set_warn(): void
    {
        $this->assertStringContainsString('OK    0 role(s) outside the built-in 14', $this->run_());
        DB::table('role_settings')->where('role_id', Role::findByName('accountant')->id)->update(['is_system' => false]);

        $this->assertStringContainsString('WARN  1 role(s) outside the built-in 14', $this->run_());
    }

    public function test_a_missing_permission_key_fails(): void
    {
        $this->assertStringContainsString('OK    all ', $this->run_());
        DB::table('permissions')->where('name', 'staff.permissions.grant_below')->delete();

        $this->assertStringContainsString('FAIL  permission key(s) missing: staff.permissions.grant_below', $this->run_());
    }

    public function test_role_switches_that_are_wrong_are_named(): void
    {
        $this->assertStringNotContainsString(': switch ', $this->run_());
        Role::findByName('admission_officer')->revokePermissionTo('parents.manage');
        Role::findByName('accountant')->givePermissionTo('parents.manage');
        Role::findByName('print_coordinator')->revokePermissionTo('examinations.print');
        $out = $this->run_();

        $this->assertStringContainsString('WARN  role admission_officer: switch parents.manage ON', $out);
        $this->assertStringContainsString('WARN  role accountant: switch parents.manage OFF', $out);
        $this->assertStringContainsString('WARN  role print_coordinator: switch examinations.print ON', $out);
    }

    public function test_report_layouts_and_school_profile_are_checked(): void
    {
        $out = $this->run_();
        $this->assertStringContainsString('FAIL  0 of 5 report card layouts present', $out);
        $this->assertStringContainsString('WARN  school name set: no, motto set: no', $out);

        $this->seed(ReportingSeeder::class);
        Setting::updateOrCreate(['key' => 'reports.school_name'], ['value' => 'Test School']);
        Setting::updateOrCreate(['key' => 'reports.school_motto'], ['value' => 'Test motto']);
        $out = $this->run_();

        $this->assertStringContainsString('OK    5 of 5 report card layouts present', $out);
        $this->assertStringContainsString('OK    school name set: yes, motto set: yes', $out);
    }

    public function test_failed_jobs_warn(): void
    {
        $this->assertStringContainsString('OK    0 failed job(s)', $this->run_());
        DB::table('failed_jobs')->insert(['uuid' => 'u-1', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $this->assertStringContainsString('WARN  1 failed job(s)', $this->run_());
    }

    public function test_queue_cache_and_session_tables_are_present(): void
    {
        // The failing case needs DDL, which would end the test transaction; the table list is the same one the check reads.
        $this->assertStringContainsString('OK    queue, cache and session tables exist', $this->run_());
        foreach (['jobs', 'failed_jobs', 'cache', 'cache_locks', 'sessions'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_an_unwritable_private_storage_folder_fails(): void
    {
        $this->assertStringContainsString('OK    private storage folder exists and is writable: yes', $this->run_());

        config(['filesystems.disks.private.root' => storage_path('app/no-such-folder-'.uniqid())]);

        $this->assertStringContainsString('FAIL  private storage folder exists and is writable: no', $this->run_());
    }

    public function test_a_mail_driver_that_discards_mail_warns_on_production_only(): void
    {
        config(['mail.default' => 'log']);
        $this->assertStringContainsString('OK    mail driver is a real mailer: no', $this->run_());

        $this->app['env'] = 'production';
        $this->assertStringContainsString('WARN  mail driver is a real mailer: no', $this->run_());

        config(['mail.default' => 'smtp']);
        $this->assertStringContainsString('OK    mail driver is a real mailer: yes', $this->run_());
    }

    public function test_the_portal_invite_email_flag_is_reported_as_a_boolean(): void
    {
        $this->assertStringContainsString('OK    PORTAL_INVITE_EMAIL is false', $this->run_());
        config(['portal.invite_email' => true]);

        $this->assertStringContainsString('WARN  PORTAL_INVITE_EMAIL is true', $this->run_());
    }

    public function test_guardians_with_a_login_are_counted_and_open_exam_windows_warn(): void
    {
        $out = $this->run_();
        $this->assertStringContainsString('OK    0 guardian(s) have a portal login', $out);
        $this->assertStringContainsString('OK    0 exam window(s) open', $out);

        Guardian::factory()->create(['user_id' => User::factory()->create()->id]);
        ExaminationWindow::factory()->create([
            'academic_year_id' => $this->year->id, 'term_id' => $this->term->term_id, 'section_id' => Section::first()->id,
        ]);
        $out = $this->run_();

        $this->assertStringContainsString('OK    1 guardian(s) have a portal login', $out);
        $this->assertStringContainsString('WARN  1 exam window(s) open', $out);
    }

    public function test_it_counts_term_one_cards_parents_can_open_and_those_that_stay_hidden(): void
    {
        $levelTerm = DB::table('level_terms as lt')->join('terms as t', 't.id', '=', 'lt.term_id')->where('lt.level', 'secondary')->orderBy('t.sort_order')->value('lt.id');
        $class = $this->classOf('Year 10');
        $template = ReportTemplate::factory()->create()->id;
        [$a, $b, $c] = [$this->enrolStudent($class), $this->enrolStudent($class), $this->enrolStudent($class)];
        ReportCard::factory()->create(['template_id' => $template, 'student_id' => $a->id, 'level_term_id' => $levelTerm, 'status' => 'published']);
        ReportCard::factory()->create(['template_id' => $template, 'student_id' => $b->id, 'level_term_id' => $levelTerm, 'status' => 'approved']);
        // An old published version is replaced by a newer draft: only the latest version counts, so this pupil is not visible.
        ReportCard::factory()->create(['template_id' => $template, 'student_id' => $c->id, 'level_term_id' => $levelTerm, 'status' => 'superseded', 'version' => 1]);
        ReportCard::factory()->create(['template_id' => $template, 'student_id' => $c->id, 'level_term_id' => $levelTerm, 'status' => 'draft', 'version' => 2]);

        $out = $this->run_();

        $this->assertStringContainsString('OK    secondary: Term 1 report cards, 1 visible to parents, 2 not published', $out);
    }

    public function test_it_writes_nothing_and_prints_no_personal_data(): void
    {
        $person = User::factory()->create(['name' => 'Zed Canary', 'email' => 'canary.person@example.test', 'login_phone' => '+255700000999']);
        Guardian::factory()->create(['full_name' => 'Yan Hidden', 'phone' => '0700000888', 'user_id' => $person->id]);
        $tables = ['users', 'guardians', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'role_settings', 'settings', 'audit_events', 'migrations', 'failed_jobs', 'jobs', 'cache', 'sessions'];
        $count = fn () => collect($tables)->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
        $before = $count();

        $out = $this->run_();

        $this->assertSame($before, $count());
        foreach (['Zed', 'Canary', 'canary', 'Yan', 'Hidden', '0700000888', '255700000999'] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
    }
}
