<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Attendance\Support\PortalAttendance;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 7a-3: the attendance tab reads date and status of the guardian's own child only. Staff notes and the recorder never reach the page. */
class PortalAttendanceTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const NOTE = 'Canary note: collected by uncle';

    private const RECORDER = 'Canary Recorder Teacher';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    private function parentOf(Student $child): User
    {
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);

        return $user;
    }

    private function child(): Student
    {
        return $this->enrolStudent($this->classOf('Year 10'));
    }

    /** @param  list<array{string, string}>  $days */
    private function register(Student $s, int $termId, array $days, bool $canary = false): void
    {
        $recorder = $this->makeUser('admin');
        $recorder->update(['name' => self::RECORDER]);
        $classId = DB::table('student_enrollments')->where('student_id', $s->id)->value('class_id');
        foreach ($days as [$date, $status]) {
            DB::table('daily_attendance')->insert([
                'class_id' => $classId, 'student_id' => $s->id, 'term_id' => $termId, 'attendance_date' => $date, 'status' => $status,
                'note' => $canary ? self::NOTE : null, 'recorded_by' => $canary ? $recorder->id : null, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_page_shows_totals_and_days_and_never_the_note_or_the_recorder(): void
    {
        $child = $this->child();
        $parent = $this->parentOf($child);
        $this->register($child, $this->term->term_id, [['2027-01-05', 'present'], ['2027-01-06', 'late'], ['2027-01-07', 'absent'], ['2027-01-08', 'excused']], true);

        $res = $this->actingAs($parent)->get(route('portal.child.attendance', $child->id))->assertOk();
        $props = $res->viewData('page')['props'];

        $this->assertSame(['present' => 1, 'late' => 1, 'absent' => 1, 'excused' => 1, 'total' => 4, 'rate' => 50], $props['summary']);
        $this->assertCount(4, $props['days']);
        $this->assertSame(['date', 'status'], array_keys($props['days'][0]));
        $this->assertSame('Fri 8 Jan 2027', $props['days'][0]['date']);
        $this->assertStringNotContainsString('Canary', $res->getContent());
        $this->assertStringNotContainsString('uncle', $res->getContent());
    }

    public function test_nothing_recorded_reads_as_no_register_and_never_as_zero_percent(): void
    {
        $child = $this->child();
        $parent = $this->parentOf($child);

        $props = $this->actingAs($parent)->get(route('portal.child.attendance', $child->id))->assertOk()->viewData('page')['props'];

        $this->assertSame([], $props['terms']);
        $this->assertNull($props['summary']);
        $this->assertNull($props['term']);
        $this->assertSame([], $props['days']);
    }

    public function test_only_terms_with_rows_are_offered_and_a_foreign_or_bad_term_is_404(): void
    {
        $child = $this->child();
        $other = $this->child();
        $parent = $this->parentOf($child);
        $term2 = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 2, 'name' => 'Term 2']);
        $empty = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 3, 'name' => 'Term 3']);
        $this->register($child, $this->term->term_id, [['2027-01-05', 'present']]);
        $this->register($child, $term2->id, [['2027-05-05', 'absent']]);
        $this->register($other, $empty->id, [['2027-09-05', 'present']]);

        $props = $this->actingAs($parent)->get(route('portal.child.attendance', $child->id))->viewData('page')['props'];
        $this->assertSame([$term2->id, $this->term->term_id], array_column($props['terms'], 'id'));
        $this->assertSame($term2->id, $props['term']);

        $this->actingAs($parent)->get(route('portal.child.attendance', [$child->id, 'term' => $this->term->term_id]))->assertOk();
        foreach ([$empty->id, 'abc', '-1', '1.5', '999999', ''] as $bad) {
            $this->actingAs($parent)->get(route('portal.child.attendance', [$child->id, 'term' => $bad]))->assertNotFound();
        }
        foreach (['0', 'x', '-2', '51', '1.5'] as $bad) {
            $this->actingAs($parent)->get(route('portal.child.attendance', [$child->id, 'page' => $bad]))->assertNotFound();
        }
    }

    public function test_another_familys_child_is_404_and_the_reader_itself_refuses_a_stranger(): void
    {
        [$mine, $other] = [$this->child(), $this->child()];
        $parent = $this->parentOf($mine);
        $this->register($other, $this->term->term_id, [['2027-01-05', 'present']]);

        $this->actingAs($parent)->get(route('portal.child.attendance', $other->id))->assertNotFound();
        $this->expectException(NotFoundHttpException::class);
        $this->actingAs($parent);
        app(PortalAttendance::class)->terms($parent, $other->id);
    }

    public function test_days_are_paged_thirty_at_a_time(): void
    {
        $child = $this->child();
        $parent = $this->parentOf($child);
        $days = [];
        for ($i = 0; $i < 35; $i++) {
            $days[] = [date('Y-m-d', strtotime("2027-01-01 +{$i} days")), 'present'];
        }
        $this->register($child, $this->term->term_id, $days);

        $first = $this->actingAs($parent)->get(route('portal.child.attendance', $child->id))->viewData('page')['props'];
        $second = $this->actingAs($parent)->get(route('portal.child.attendance', [$child->id, 'page' => 2]))->viewData('page')['props'];

        $this->assertCount(30, $first['days']);
        $this->assertTrue($first['more']);
        $this->assertCount(5, $second['days']);
        $this->assertFalse($second['more']);
    }

    public function test_the_attendance_query_count_does_not_grow_with_the_rows_or_children(): void
    {
        $child = $this->child();
        $parent = $this->parentOf($child);
        $this->register($child, $this->term->term_id, [['2027-01-05', 'present']]);
        $count = function () use ($child, $parent): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($parent)->get(route('portal.child.attendance', $child->id))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->actingAs($parent)->get(route('portal.child.attendance', $child->id));
        $few = $count();
        $this->register($child, $this->term->term_id, array_map(fn ($i) => [date('Y-m-d', strtotime("2027-02-01 +{$i} days")), 'present'], range(0, 20)));

        $this->assertSame($few, $count());
    }
}
