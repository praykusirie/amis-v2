<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\CorrectResultAction;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** Who may correct which section after release. The marks permission is held in every case, so only the Policy can refuse. */
class CorrectionAccessTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const SECTIONS = ['early_years', 'primary', 'lower_secondary', 'igcse', 'a_level'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    private function levelTermFor(string $code): LevelTerm
    {
        return LevelTerm::where('level', in_array($code, ['early_years', 'primary'], true) ? 'primary' : 'secondary')->firstOrFail();
    }

    /** @return list<string> */
    private function correctable(User $user): array
    {
        return array_values(array_filter(self::SECTIONS, fn (string $code) => Gate::forUser($user)->allows('correct', [ResultCorrection::class, $this->levelTermFor($code), Section::where('code', $code)->firstOrFail()])));
    }

    public function test_c20_each_role_corrects_only_its_own_sections(): void
    {
        $everyone = self::SECTIONS;
        $cases = [
            ['super_admin', [], $everyone],
            ['admin', [], $everyone],
            ['head_of_primary', ['primary'], ['primary']],
            ['head_of_primary', ['early_years', 'primary'], ['early_years', 'primary']],
            ['head_of_secondary', ['igcse'], ['igcse']],
            ['head_of_secondary', ['lower_secondary', 'a_level'], ['lower_secondary', 'a_level']],
            ['head_of_secondary', ['primary'], []], // a secondary head cannot correct primary even if given the section
            ['deputy_lower_secondary', ['lower_secondary'], ['lower_secondary']],
            ['deputy_lower_secondary', ['igcse'], ['lower_secondary']], // the band comes from the role, not the section list: igcse stays out
            ['deputy_upper_secondary', ['igcse'], ['igcse', 'a_level']],
            ['deputy_upper_secondary', ['lower_secondary'], ['igcse', 'a_level']], // lower secondary stays out
            ['homeroom_teacher', ['primary'], []],
            ['assistant_teacher', ['primary'], []],
            ['subject_teacher', ['igcse'], []],
            ['accountant', [], []],
            ['admission_officer', [], []],
            ['parent', [], []],
        ];
        foreach ($cases as [$role, $sections, $expected]) {
            $user = $this->makeUser($role, ...$sections);
            // Hold the permission the page needs, so a refusal can only come from the Policy.
            $user->givePermissionTo(Permission::firstOrCreate(['name' => 'results.save', 'guard_name' => 'web']));
            $this->assertSame($expected, $this->correctable($user->fresh()), "{$role} with ".implode(',', $sections));
        }
    }

    public function test_c20b_a_term_of_the_other_level_is_refused_even_for_an_admin(): void
    {
        $admin = $this->makeUser('admin');
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'results.save', 'guard_name' => 'web']));

        $this->assertFalse(Gate::forUser($admin)->allows('correct', [ResultCorrection::class, $this->levelTermFor('igcse'), Section::where('code', 'primary')->firstOrFail()]));
    }

    public function test_c21_a_deputy_with_all_classes_reaches_every_secondary_section_but_not_primary(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $deputy->givePermissionTo(Permission::firstOrCreate(['name' => 'deputy.all_classes', 'guard_name' => 'web']));

        $this->assertSame(['lower_secondary', 'igcse', 'a_level'], $this->correctable($deputy->fresh()));
    }

    public function test_c22_a_head_without_the_marks_permission_is_refused(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        UserPermissionRevoke::create(['user_id' => $head->id, 'permission_id' => Permission::findByName('results.save')->id]);

        $this->assertSame([], $this->correctable($head->fresh()));
    }

    public function test_c23_a_teacher_with_every_marks_permission_still_cannot_correct_and_an_inactive_head_cannot(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $teacher->givePermissionTo(Permission::firstOrCreate(['name' => 'level_terms.manage', 'guard_name' => 'web']));
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $head->update(['is_active' => false]);

        $this->assertSame([], $this->correctable($teacher->fresh()));
        $this->assertSame([], $this->correctable($head->fresh()));
    }

    public function test_c24_the_action_checks_the_policy_itself(): void
    {
        $other = $this->makeUser('head_of_secondary', 'a_level');
        $term = $this->pastTerm();
        $physics = $this->makeSubject('Physics', 'igcse');

        $this->expectException(AuthorizationException::class);
        app(CorrectResultAction::class)->execute([
            'level_term_id' => $term->id, 'student_id' => 1, 'subject_id' => $physics->id, 'reason' => 'A reason that is long enough.',
            'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 50, 'version' => 0]],
        ], $other);
        $this->assertSame(0, NumericScore::count());
    }
}
