<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The staff "Parent portal access" list loads with real guardians in it, under strict model mode (a missing attribute is an exception, not a null). */
class PortalAccessListTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Model::shouldBeStrict(true);
    }

    protected function tearDown(): void
    {
        Model::shouldBeStrict($this->app->environment(['local', 'testing']));
        parent::tearDown();
    }

    private function link(Guardian $guardian, Student $child): void
    {
        DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
    }

    public function test_the_list_counts_active_children_and_loads_in_every_state(): void
    {
        $admin = $this->makeUser('admin');
        $two = Guardian::factory()->create(['full_name' => 'Aaa Two Children']);
        $this->link($two, $this->enrolStudent($this->classOf('Year 10')));
        $this->link($two, $this->enrolStudent($this->classOf('Year 7')));
        $left = Guardian::factory()->create(['full_name' => 'Zzz Left Pupil']);
        $gone = $this->enrolStudent($this->classOf('Year 10'));
        $gone->update(['status' => 'left', 'left_at' => now()]);
        $this->link($left, $gone);
        $signedIn = Guardian::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->link($signedIn, $this->enrolStudent($this->classOf('Year 10')));

        $rows = collect($this->actingAs($admin)->get(route('portal-access.index'))->assertOk()->viewData('page')['props']['guardians']['data'])->keyBy('id');

        $this->assertSame(2, $rows[$two->id]['children']);
        $this->assertSame(0, $rows[$left->id]['children'] ?? 0, 'a guardian of a left pupil is listed with no children or not at all');
        foreach (['none', 'invited', 'active', 'never'] as $state) {
            $this->actingAs($admin)->get(route('portal-access.index', ['state' => $state]))->assertOk();
        }
    }
}
