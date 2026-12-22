<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** Who may release or withdraw which section. The permission is held in every case, so only the Policy can refuse. */
class ReleaseAccessTest extends TestCase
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

    /** @return list<string> the section codes the user may release */
    private function releasable(User $user): array
    {
        return array_values(array_filter(self::SECTIONS, fn (string $code) => Gate::forUser($user)->allows('release', [ResultRelease::class, $this->levelTermFor($code), Section::where('code', $code)->firstOrFail()])));
    }

    public function test_r2_each_role_releases_only_its_own_sections(): void
    {
        $everyone = self::SECTIONS;
        $cases = [
            ['super_admin', [], $everyone],
            ['admin', [], $everyone],
            ['head_of_primary', ['primary'], ['primary']],
            ['head_of_primary', ['early_years'], ['early_years']],
            ['head_of_primary', ['early_years', 'primary'], ['early_years', 'primary']],
            ['head_of_secondary', ['igcse'], ['igcse']],
            ['head_of_secondary', ['lower_secondary', 'a_level'], ['lower_secondary', 'a_level']],
            ['deputy_lower_secondary', ['lower_secondary'], ['lower_secondary']],
            ['deputy_upper_secondary', ['igcse'], ['igcse', 'a_level']],
            ['homeroom_teacher', ['primary'], []],
            ['assistant_teacher', ['primary'], []],
            ['subject_teacher', ['igcse'], []],
            ['accountant', [], []],
            ['admission_officer', [], []],
            ['parent', [], []],
        ];
        foreach ($cases as [$role, $sections, $expected]) {
            $user = $this->makeUser($role, ...$sections);
            // Hold the permission the screen needs, so a refusal can only come from the Policy.
            $user->givePermissionTo(Permission::firstOrCreate(['name' => 'level_terms.manage', 'guard_name' => 'web']));
            $this->assertSame($expected, $this->releasable($user->fresh()), "{$role} with ".implode(',', $sections));
        }
    }

    public function test_r2_a_deputy_with_all_classes_reaches_every_secondary_section_but_not_primary(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $deputy->givePermissionTo(Permission::firstOrCreate(['name' => 'deputy.all_classes', 'guard_name' => 'web']));

        $this->assertSame(['lower_secondary', 'igcse', 'a_level'], $this->releasable($deputy->fresh()));
    }

    public function test_r2_a_section_of_the_wrong_level_is_refused_even_for_an_admin(): void
    {
        $admin = $this->makeUser('admin');

        $this->assertFalse(Gate::forUser($admin)->allows('release', [ResultRelease::class, $this->levelTermFor('igcse'), Section::where('code', 'primary')->firstOrFail()]));
    }

    public function test_r2_a_head_without_the_level_terms_permission_is_refused(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        UserPermissionRevoke::create(['user_id' => $head->id, 'permission_id' => Permission::findByName('level_terms.manage')->id]);

        $this->assertSame([], $this->releasable($head->fresh()));
    }

    public function test_r3_the_action_checks_the_policy_itself(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $term = $this->pastTerm();

        $this->expectException(AuthorizationException::class);
        app(ReleaseSectionResultsAction::class)->execute($term, Section::where('code', 'igcse')->firstOrFail(), $teacher);
    }

    public function test_the_routes_refuse_a_teacher_and_a_head_of_another_section(): void
    {
        $term = $this->pastTerm();
        $igcse = Section::where('code', 'igcse')->firstOrFail();
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $teacher->givePermissionTo(Permission::firstOrCreate(['name' => 'level_terms.manage', 'guard_name' => 'web']));
        $other = $this->makeUser('head_of_secondary', 'a_level');

        $this->actingAs($teacher)->get('/assessment/releases')->assertForbidden();
        $this->actingAs($teacher)->post('/assessment/releases', ['level_term_id' => $term->id, 'section_id' => $igcse->id])->assertForbidden();
        $this->actingAs($other)->post('/assessment/releases', ['level_term_id' => $term->id, 'section_id' => $igcse->id])->assertForbidden();
        $this->assertSame(0, ResultRelease::count());
    }
}
