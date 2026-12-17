<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EntryWindowTest extends TestCase
{
    use RefreshDatabase;

    /** The window end used throughout, stored in UTC. */
    private const ENDS = '2026-12-17 20:59:59';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    private function levelTerm(bool $current, string $status, ?string $ends = null, ?string $period = null): LevelTerm
    {
        $term = Term::factory()->create(['academic_year_id' => AcademicYear::factory()->create()->id]);
        $levelTerm = LevelTerm::factory()->create([
            'term_id' => $term->id, 'level' => 'primary', 'status' => $status,
            'allow_edit' => $ends !== null, 'unlock_until' => $ends, 'current_assessment' => $period,
        ]);
        $pointer = $current ? $levelTerm : LevelTerm::factory()->create(['level' => 'primary', 'term_id' => Term::factory()]);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $pointer->id]);

        return $levelTerm;
    }

    private function scored(string $rule, ?string $opens): SchemeComponent
    {
        return SchemeComponent::factory()->create([
            'scheme_version_id' => SchemeVersion::factory()->create(['window_rule' => $rule])->id,
            'opens_window' => $opens,
        ]);
    }

    private function allowed(LevelTerm $levelTerm, User $actor, ?SchemeComponent $component = null): bool
    {
        try {
            DB::transaction(fn () => app(EntryWindow::class)->assertOpen($levelTerm->id, $actor, $component));

            return true;
        } catch (EntryLockedException) {
            return false;
        }
    }

    /** @return iterable<string, array{bool, string, bool, string, bool}> current, status, window, role, allowed */
    public static function termGate(): iterable
    {
        yield 'current open term' => [true, 'open', false, 'subject_teacher', true];
        yield 'current closed term' => [true, 'closed', false, 'subject_teacher', false];
        yield 'closed term, super_admin' => [true, 'closed', false, 'super_admin', false];
        yield 'closed term, admin' => [true, 'closed', false, 'admin', false];
        yield 'closed term, head_of_primary' => [true, 'closed', false, 'head_of_primary', false];
        yield 'closed term with window, teacher' => [true, 'closed', true, 'subject_teacher', true];
        yield 'past closed term with window, teacher' => [false, 'closed', true, 'subject_teacher', true];
        yield 'past open term, teacher' => [false, 'open', false, 'subject_teacher', false];
        yield 'past open term, admin' => [false, 'open', false, 'admin', false];
    }

    #[DataProvider('termGate')]
    public function test_the_term_gate(bool $current, string $status, bool $window, string $role, bool $allowed): void
    {
        $this->travelTo('2026-12-17 12:00:00');
        $levelTerm = $this->levelTerm($current, $status, $window ? self::ENDS : null);

        $this->assertSame($allowed, $this->allowed($levelTerm, $this->user($role)));
    }

    public function test_a_window_is_stored_in_utc_and_ends_on_its_exact_second(): void
    {
        $levelTerm = $this->levelTerm(true, 'closed', self::ENDS);
        $teacher = $this->user('subject_teacher');
        $this->assertSame(self::ENDS, DB::table('level_terms')->where('id', $levelTerm->id)->value('unlock_until'));
        $this->assertSame('2026-12-17 23:59:59', $levelTerm->unlock_until->setTimezone('Africa/Dar_es_Salaam')->format('Y-m-d H:i:s'));

        $this->travelTo('2026-12-17 20:59:58.999999');
        $this->assertTrue($this->allowed($levelTerm, $teacher));
        $this->assertTrue($levelTerm->isEditWindowOpen());

        $this->travelTo('2026-12-17 20:59:59.000000');
        $this->assertFalse($this->allowed($levelTerm, $teacher));
        $this->assertFalse($levelTerm->isEditWindowOpen());
        // The same instant written as school time.
        $this->travelTo('2026-12-17T23:59:59+03:00');
        $this->assertFalse($this->allowed($levelTerm, $teacher));
    }

    public function test_a_window_opens_only_its_own_level_and_term(): void
    {
        $this->travelTo('2026-12-17 12:00:00');
        $withWindow = $this->levelTerm(false, 'closed', self::ENDS);
        $otherLevel = LevelTerm::factory()->closed()->create(['term_id' => $withWindow->term_id, 'level' => 'secondary']);
        $otherTerm = LevelTerm::factory()->closed()->create(['term_id' => Term::factory(), 'level' => 'primary']);
        $teacher = $this->user('subject_teacher');

        $this->assertTrue($this->allowed($withWindow, $teacher));
        $this->assertFalse($this->allowed($otherLevel, $teacher));
        $this->assertFalse($this->allowed($otherTerm, $teacher));
    }

    public function test_the_old_flag_alone_opens_nothing(): void
    {
        $levelTerm = $this->levelTerm(true, 'closed');
        $levelTerm->update(['allow_edit' => true]);

        $this->assertFalse($this->allowed($levelTerm, $this->user('admin')));
    }

    public function test_the_window_is_read_again_at_save_time(): void
    {
        $this->travelTo('2026-12-17 12:00:00');
        $levelTerm = $this->levelTerm(true, 'closed', self::ENDS);
        $teacher = $this->user('subject_teacher');
        // Closed by an admin after the page loaded the term.
        LevelTerm::whereKey($levelTerm->id)->update(['unlock_until' => null, 'allow_edit' => false]);

        $this->assertFalse($this->allowed($levelTerm, $teacher));
    }

    public function test_locked_is_not_a_validation_error(): void
    {
        $levelTerm = $this->levelTerm(true, 'closed');

        try {
            app(EntryWindow::class)->assertOpen($levelTerm->id, $this->user('admin'));
            $this->fail('allowed');
        } catch (EntryLockedException $e) {
            $this->assertNotInstanceOf(InvalidArgumentException::class, $e);
            $this->assertNotInstanceOf(ValidationException::class, $e);
            $this->assertNotSame('', $e->getMessage());
        }
    }

    /** @return iterable<string, array{string|null, string|null, string, bool}> period, component opens, role, allowed */
    public static function periodGate(): iterable
    {
        yield 'nothing set, monthly' => [null, 'monthly', 'subject_teacher', true];
        yield 'nothing set, midterm' => [null, 'midterm', 'subject_teacher', false];
        yield 'monthly, midterm' => ['monthly', 'midterm', 'subject_teacher', false];
        yield 'midterm, monthly stays open' => ['midterm', 'monthly', 'subject_teacher', true];
        yield 'midterm, midterm' => ['midterm', 'midterm', 'subject_teacher', true];
        yield 'midterm, endterm' => ['midterm', 'endterm', 'subject_teacher', false];
        yield 'endterm, all open' => ['endterm', 'endterm', 'homeroom_teacher', true];
        yield 'component set to any time' => [null, null, 'subject_teacher', true];
        yield 'admin never blocked' => ['monthly', 'endterm', 'admin', true];
        yield 'super_admin never blocked' => ['monthly', 'endterm', 'super_admin', true];
        yield 'head_of_primary never blocked' => ['monthly', 'endterm', 'head_of_primary', true];
        yield 'head_of_secondary is blocked' => ['monthly', 'endterm', 'head_of_secondary', false];
    }

    #[DataProvider('periodGate')]
    public function test_the_primary_period_gate(?string $period, ?string $opens, string $role, bool $allowed): void
    {
        $levelTerm = $this->levelTerm(true, 'open', period: $period);

        $this->assertSame($allowed, $this->allowed($levelTerm, $this->user($role), $this->scored('cumulative_assessment', $opens)));
    }

    public function test_secondary_terms_have_no_period(): void
    {
        $levelTerm = $this->levelTerm(true, 'open');
        $levelTerm->update(['level' => 'secondary']);
        CurrentLevelTerm::query()->update(['level' => 'secondary']);

        $this->assertTrue($this->allowed($levelTerm, $this->user('subject_teacher'), $this->scored('cumulative_assessment', 'endterm')));
    }

    public function test_other_window_rules_have_no_period(): void
    {
        $levelTerm = $this->levelTerm(true, 'open', period: 'monthly');

        $this->assertTrue($this->allowed($levelTerm, $this->user('subject_teacher'), $this->scored('term_open', 'endterm')));
    }

    public function test_a_window_does_not_lift_the_period_for_teachers(): void
    {
        $this->travelTo('2026-12-17 12:00:00');
        $levelTerm = $this->levelTerm(true, 'closed', self::ENDS, 'midterm');
        $endterm = $this->scored('cumulative_assessment', 'endterm');

        $this->assertFalse($this->allowed($levelTerm, $this->user('subject_teacher'), $endterm));
        $this->assertTrue($this->allowed($levelTerm, $this->user('admin'), $endterm));
    }
}
