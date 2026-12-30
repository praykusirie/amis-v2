<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\EnsurePortalOnlyUser;
use App\Models\User;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Policies\ParentChildPolicy;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 7a-2 guard checks that closed the gaps an independent mutation run found (policy answer, allow-list families, exact portal props). */
class PortalGuardsExtraTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->seed(ReportingSeeder::class);
    }

    /** @param  list<Student>  $children */
    private function parentOf(array $children): User
    {
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        foreach ($children as $child) {
            DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        }

        return $user;
    }

    /** @return list<string> */
    private function keysOf(mixed $value): array
    {
        $keys = [];
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (is_string($k)) {
                    $keys[] = $k;
                }
                $keys = [...$keys, ...$this->keysOf($v)];
            }
        }

        return $keys;
    }

    public function test_the_child_policy_answers_for_the_guardian_link_alone(): void
    {
        [$mine, $other] = [$this->enrolStudent($this->classOf('Year 10')), $this->enrolStudent($this->classOf('Year 10'))];
        $parent = $this->parentOf([$mine]);
        $policy = new ParentChildPolicy;

        $this->assertTrue($policy->viewChild($parent, $mine->id));
        $this->assertFalse($policy->viewChild($parent, $other->id), 'a pupil of another family');
        $this->assertFalse($policy->viewChild($parent, $other->id + 9999), 'an unknown pupil');

        $parent->forceFill(['is_active' => false])->save();
        $this->assertFalse($policy->viewChild($parent->fresh(), $mine->id), 'an inactive account');
    }

    public function test_the_portal_only_allow_list_only_opens_portal_account_and_sign_out_routes(): void
    {
        $open = '/^(home|dashboard|logout|portal\.|parent\.report-cards\.|settings\.sessions\.|profile\.|password\.|appearance$|two-factor\.)/';
        $names = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => (string) $r->getName())->filter()->unique();

        $leaks = $names->filter(fn (string $name) => Str::is(EnsurePortalOnlyUser::ALLOWED, $name) && ! preg_match($open, $name))->values()->all();

        $this->assertSame([], $leaks, 'a parent-only account would reach these routes');
    }

    public function test_no_portal_page_prop_carries_a_hold_fee_rank_or_comment_key_and_a_child_has_exactly_five_fields(): void
    {
        $mine = $this->enrolStudent($this->classOf('Year 10'));
        $parent = $this->parentOf([$mine]);

        foreach (['portal.home' => [], 'portal.child' => [$mine->id], 'portal.child.reports' => [$mine->id], 'portal.child.results' => [$mine->id]] as $name => $args) {
            $props = $this->actingAs($parent)->get(route($name, $args))->assertOk()->viewData('page')['props'];
            $own = array_diff_key($props, array_flip(['auth', 'flash', 'ziggy', 'name', 'quote', 'sidebarOpen', 'errors', 'navigation', 'schoolTerms']));
            $this->assertSame([], array_values(array_intersect(['held', 'hold', 'fee_hold', 'fees', 'balance', 'rank', 'comment', 'comments'], $this->keysOf($own))), "{$name} props");
        }

        $child = $this->actingAs($parent)->get(route('portal.child', $mine->id))->viewData('page')['props']['child'];
        $keys = array_keys($child);
        sort($keys);
        $this->assertSame(['class', 'has_photo', 'id', 'name', 'section'], $keys);
    }
}
