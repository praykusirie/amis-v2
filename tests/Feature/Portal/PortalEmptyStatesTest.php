<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 7a-3: exams, fees and notices are honest empty states with no data access beyond the ownership check. */
class PortalEmptyStatesTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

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

    public function test_the_three_tabs_render_for_own_children_and_404_for_others(): void
    {
        [$mine, $other] = [$this->enrolStudent($this->classOf('Year 10')), $this->enrolStudent($this->classOf('Year 10'))];
        $parent = $this->parentOf($mine);

        foreach (['exams' => 'portal/exams', 'fees' => 'portal/fees', 'notices' => 'portal/notices'] as $tab => $component) {
            $this->actingAs($parent)->get(route("portal.child.{$tab}", $mine->id))->assertOk()
                ->assertInertia(fn ($p) => $p->component($component)->where('child.id', $mine->id))
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->actingAs($parent)->get(route("portal.child.{$tab}", $other->id))->assertNotFound();
        }
    }

    public function test_the_empty_tabs_cost_no_more_queries_than_the_overview_ownership_check(): void
    {
        $child = $this->enrolStudent($this->classOf('Year 10'));
        $parent = $this->parentOf($child);
        $queries = function (string $name) use ($child, $parent): array {
            $this->actingAs($parent)->get(route($name, $child->id));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($parent)->get(route($name, $child->id))->assertOk();
            $log = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            return $log;
        };

        foreach (['portal.child.exams', 'portal.child.fees', 'portal.child.notices'] as $name) {
            $log = $queries($name);
            $this->assertSame([], array_values(array_filter($log, fn ($q) => preg_match('/daily_attendance|report_cards|result_snapshots|notices|fees/i', $q))), $name);
            $this->assertLessThan(count($queries('portal.child')), count($log), $name.' asks less than the overview, which also reads the cards');
        }
    }
}
