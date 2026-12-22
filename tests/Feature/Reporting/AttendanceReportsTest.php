<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Jobs\GenerateReportExportJob;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AttendanceWorld;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** R35 and R36: the three daily attendance reports, who reaches them, and how they export. Today is Wednesday 2027-02-10. */
class AttendanceReportsTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;
    use ReportsWorld;

    private const REGISTER = '/reports/attendance/attendance-register';

    private const SNAPSHOT = '/reports/attendance/attendance-snapshot';

    private const HISTORY = '/reports/attendance/attendance-history';

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        Storage::fake('private');
    }

    private function mark(SchoolClass $class, Student $s, string $date, string $status, ?string $note = null): void
    {
        DailyAttendance::create(['class_id' => $class->id, 'student_id' => $s->id, 'term_id' => $this->termRow->id, 'attendance_date' => $date, 'status' => $status, 'note' => $note, 'version' => 1]);
    }

    private function exporter(string $role, string ...$sections): User
    {
        $user = $this->makeUser($role, ...$sections);
        $user->givePermissionTo('files.download');

        return $user;
    }

    /** @return list<list<mixed>> */
    private function download(User $user, string $url, array $body, string $format = 'csv'): array
    {
        $res = $this->actingAs($user)->post($url.'/exports', ['format' => $format] + $body)->assertOk();
        file_put_contents($path = Storage::disk('private')->path('t.'.$format), $res->streamedContent());

        return $this->readRows($path, $format);
    }

    public function test_r36_reception_reaches_the_attendance_reports_but_not_the_marks_ones(): void
    {
        $reception = $this->makeUser('admission_officer');

        $page = $this->actingAs($reception)->get('/reports/attendance')->assertOk();
        $this->assertSame(['attendance-register', 'attendance-snapshot', 'attendance-history'], array_column($this->props($page)['reports'], 'key'));
        $this->actingAs($reception)->get('/reports/attendance/assessment-absences')->assertForbidden();
        $this->actingAs($reception)->get('/reports/results')->assertForbidden();
        $this->actingAs($this->makeUser('accountant'))->get('/reports/attendance')->assertForbidden();
        $this->actingAs($this->makeUser('parent'))->get(self::SNAPSHOT)->assertForbidden();
    }

    public function test_r36_a_teacher_with_both_rights_sees_all_four_cards(): void
    {
        $page = $this->actingAs($this->homeroomOf($this->y3))->get('/reports/attendance')->assertOk();

        $this->assertCount(4, $this->props($page)['reports']);
    }

    public function test_r35_the_register_exports_csv_and_xlsx_with_the_saved_days_and_no_note_unless_chosen(): void
    {
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $a->update(['first_name' => 'Amy', 'last_name' => 'Zed']);
        $b->update(['first_name' => 'Ben', 'last_name' => 'Able']);
        $this->mark($this->y3, $a, '2027-02-08', 'absent', 'Flu, parent called');
        $this->mark($this->y3, $b, '2027-02-09', 'late');
        $this->mark($this->y3, $a, '2027-02-01', 'present'); // outside the range
        $reception = $this->exporter('admission_officer');
        $query = ['class_id' => $this->y3->id, 'from' => '2027-02-08', 'to' => '2027-02-10'];

        $csv = $this->download($reception, self::REGISTER, $query);
        $this->assertSame(['Date', 'Admission no', 'Student', 'Status'], array_map(fn ($v) => ltrim((string) $v, "\xEF\xBB\xBF"), $csv[0]));
        $this->assertSame([['2027-02-08', 'Zed, Amy', 'Absent'], ['2027-02-09', 'Able, Ben', 'Late']], array_map(fn ($r) => [$r[0], $r[2], $r[3]], array_slice($csv, 1)));

        $withNote = $this->download($reception, self::REGISTER, $query + ['cols' => 'date,student,note'], 'xlsx');
        $this->assertSame('Flu, parent called', $withNote[1][2]);
    }

    public function test_r35_the_snapshot_report_has_the_dashboard_counts_for_the_day(): void
    {
        [$a, $b, $c] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->mark($this->y3, $a, self::TODAY, 'present');
        $this->mark($this->y3, $b, self::TODAY, 'absent');

        $rows = $this->download($this->exporter('admission_officer'), self::SNAPSHOT, ['date' => self::TODAY]);
        $header = array_map(fn ($v) => ltrim((string) $v, "\xEF\xBB\xBF"), $rows[0]);
        $year3 = collect($rows)->first(fn ($r) => $r[0] === $this->y3->display_name);
        $row = array_combine($header, array_slice($year3, 0, count($header)));

        $this->assertEquals([3, 1, 1, 0, 0, 1, 33], [$row['Students'], $row['Present'], $row['Absent'], $row['Late'], $row['Excused'], $row['Not recorded'], $row['% present']]);
    }

    public function test_r35_a_day_with_no_school_gives_a_message_not_rows(): void
    {
        $response = $this->actingAs($this->makeUser('admission_officer'))->get(self::SNAPSHOT.'?date=2027-02-06')->assertOk();

        $this->assertStringContainsString('There is no register', $this->props($response)['meta']['problem']);
    }

    public function test_r35_the_history_report_lists_one_students_days_only_in_classes_the_person_may_open(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->mark($this->y3, $a, '2027-02-08', 'absent');
        $this->mark($this->y3, $a, '2027-02-09', 'present');
        $reception = $this->exporter('admission_officer');

        $rows = $this->download($reception, self::HISTORY, ['class_id' => $this->y3->id, 'student_id' => $a->id]);
        $this->assertSame([['2027-02-09', 'Present'], ['2027-02-08', 'Absent']], array_map(fn ($r) => [$r[0], $r[1]], array_slice($rows, 1)));

        $this->actingAs($this->homeroomOf($this->y4))->get(self::HISTORY.'?class_id='.$this->y3->id.'&student_id='.$a->id)->assertForbidden();
    }

    public function test_r35_scope_is_the_registers_not_the_marks_scope(): void
    {
        $a = $this->enrolStudent($this->y10);
        $this->mark($this->y10, $a, '2027-02-08', 'present');
        $subject = $this->makeUser('subject_teacher', 'igcse');
        $subject->givePermissionTo('attendance.daily.view');
        $this->assignTeacher($subject, $this->y10, $this->makeSubject());

        $list = $this->props($this->actingAs($subject)->get(self::REGISTER))['filters'];
        $this->assertSame([], collect($list)->firstWhere('key', 'class_id')['options']);
        $this->actingAs($subject)->get(self::REGISTER.'?class_id='.$this->y10->id)->assertForbidden();
        $this->actingAs($this->homeroomOf($this->y3))->get(self::REGISTER.'?class_id='.$this->y10->id)->assertForbidden();

        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->get(self::REGISTER.'?class_id='.$this->y10->id)->assertOk();
        $this->actingAs($this->makeUser('deputy_upper_secondary', 'igcse', 'a_level'))->get(self::REGISTER.'?class_id='.$this->y10->id)->assertOk();
        $this->actingAs($this->makeUser('admission_officer'))->get(self::REGISTER.'?class_id='.$this->y10->id)->assertOk();
    }

    public function test_r35_these_reports_export_to_csv_and_xlsx_only(): void
    {
        $this->enrolStudent($this->y3);
        $reception = $this->exporter('admission_officer');

        $this->actingAs($reception)->post(self::SNAPSHOT.'/exports', ['format' => 'pdf', 'date' => self::TODAY])->assertSessionHasErrors('format');
    }

    public function test_r35_an_export_needs_files_download_on_top_of_the_report_right(): void
    {
        $reception = $this->makeUser('admission_officer');

        $this->actingAs($reception)->post(self::SNAPSHOT.'/exports', ['format' => 'csv', 'date' => self::TODAY])->assertForbidden();
    }

    public function test_r35_a_large_range_is_queued_and_the_job_writes_the_file(): void
    {
        $a = $this->enrolStudent($this->y3);
        $now = now()->toDateTimeString();
        $rows = [];
        for ($i = 0; $i < 1001; $i++) {
            $rows[] = ['class_id' => $this->y3->id, 'student_id' => $a->id, 'term_id' => $this->termRow->id, 'attendance_date' => date('Y-m-d', strtotime('2020-01-01 +'.$i.' days')), 'status' => 'present', 'version' => 1, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('daily_attendance')->insert($rows);
        $admin = $this->exporter('admin');
        $body = ['format' => 'csv', 'class_id' => $this->y3->id, 'from' => '2020-01-01', 'to' => '2027-02-10'];

        Bus::fake();
        $this->actingAs($admin)->post(self::REGISTER.'/exports', $body)->assertRedirect();
        Bus::assertDispatched(GenerateReportExportJob::class);
        $export = ReportExport::firstOrFail();
        $this->assertSame(['queued', 1001], [$export->status, $export->row_count]);

        (new GenerateReportExportJob($export->id))->handle(app(ReportRegistry::class));
        $this->assertSame('ready', $export->fresh()->status);
        $this->assertCount(1002, $this->readRows(Storage::disk('private')->path($export->fresh()->file_path), 'csv'));
    }

    public function test_r35_the_export_audit_keeps_ids_and_dates_never_names_or_notes(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->mark($this->y3, $a, '2027-02-08', 'absent', 'SECRET-NOTE-TEXT');
        $this->download($this->exporter('admission_officer'), self::REGISTER, ['class_id' => $this->y3->id, 'from' => '2027-02-08', 'to' => '2027-02-10', 'cols' => 'date,student,note']);

        $dump = json_encode(AuditEvent::where('action', 'report.exported')->get()->map->only(['entity_id', 'before_json', 'after_json'])->all());
        $this->assertStringContainsString('attendance-register', (string) $dump);
        foreach (['SECRET-NOTE-TEXT', $a->first_name, $a->last_name] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $dump);
        }
    }

    public function test_r35_a_backwards_range_and_a_bad_date_are_refused_plainly(): void
    {
        $reception = $this->makeUser('admission_officer');
        $this->enrolStudent($this->y3);

        $res = $this->actingAs($reception)->get(self::REGISTER.'?class_id='.$this->y3->id.'&from=2027-02-10&to=2027-02-01')->assertOk();
        $this->assertSame('The first day cannot be after the last day.', $this->props($res)['meta']['problem']);
        $res = $this->actingAs($reception)->get(self::REGISTER.'?class_id='.$this->y3->id.'&from=2027-02-30');
        $res->assertOk();
        $this->assertArrayNotHasKey('from', (array) $this->props($res)['explicit']);
    }

    public function test_the_old_description_that_promised_attendance_later_is_gone(): void
    {
        $def = app(ReportRegistry::class)->findByKey('assessment-absences');

        $this->assertStringNotContainsString('come with the attendance module', $def->description());
        $this->assertSame(['results.save'], [$def->ability()]);
        $this->assertSame(Str::of('attendance.daily.view')->toString(), app(ReportRegistry::class)->findByKey('attendance-register')->ability());
    }
}
