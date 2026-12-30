<?php

namespace Tests\Feature\Planning;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8a-1: who may open, write and decide a scheme, asked as each role, for other classes, subjects, sections and bands, by id. */
class SchemeAccessTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private Term $planTerm;

    private SchoolClass $y10;

    private SchoolClass $y8;

    private SchoolClass $y3;

    private Subject $physics;

    private Subject $maths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->planTerm = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => 'Term 2', 'sort_order' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-03-26']);
        [$this->y10, $this->y8, $this->y3] = [$this->classOf('Year 10'), $this->classOf('Year 8'), $this->classOf('Year 3')];
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->maths = $this->makeSubject('Mathematics', 'igcse');
    }

    private function url(string $path, SchoolClass $c, Subject $s): string
    {
        return "/planning/schemes/{$c->id}/{$s->id}".($path === '' ? '' : "/{$path}");
    }

    private function row(SchoolClass $c, Subject $s, array $over = []): SchemeRow
    {
        return SchemeRow::factory()->create($over + ['academic_year_id' => $this->year->id, 'term_id' => $this->planTerm->id, 'class_id' => $c->id, 'subject_id' => $s->id]);
    }

    public function test_an_assigned_subject_teacher_opens_and_sets_up_only_their_own_pair(): void
    {
        $t = $this->makeUser('subject_teacher');
        $this->assignTeacher($t, $this->y10, $this->physics);

        $this->actingAs($t)->get($this->url('', $this->y10, $this->physics).'?term='.$this->planTerm->id)->assertOk();
        $this->actingAs($t)->post($this->url('setup', $this->y10, $this->physics), ['term_id' => $this->planTerm->id])->assertRedirect();
        $this->assertGreaterThan(0, SchemeRow::where(['class_id' => $this->y10->id, 'subject_id' => $this->physics->id])->count());

        foreach ([[$this->y10, $this->maths], [$this->y8, $this->physics], [$this->y3, $this->physics]] as [$c, $s]) {
            $this->actingAs($t)->get($this->url('', $c, $s).'?term='.$this->planTerm->id)->assertForbidden();
            $this->actingAs($t)->post($this->url('setup', $c, $s), ['term_id' => $this->planTerm->id])->assertForbidden();
            $this->assertSame(0, SchemeRow::where(['class_id' => $c->id, 'subject_id' => $s->id])->count());
        }
    }

    public function test_a_row_of_another_pair_cannot_be_saved_reopened_or_decided_by_id(): void
    {
        $t = $this->makeUser('subject_teacher');
        $this->assignTeacher($t, $this->y10, $this->physics);
        $foreign = $this->row($this->y10, $this->maths, ['status' => 'submitted']);

        $this->actingAs($t)->put("/planning/rows/{$foreign->id}", ['version' => 1, 'row_type' => 'teaching', 'topic' => 'x'])->assertForbidden();
        $this->actingAs($t)->post("/planning/rows/{$foreign->id}/reopen", ['note' => 'long enough note'])->assertForbidden();
        $this->actingAs($t)->post($this->url('approve', $this->y10, $this->maths), ['term_id' => $this->planTerm->id])->assertForbidden();
        $this->assertSame('submitted', $foreign->fresh()->status);
        $this->assertSame(1, $foreign->fresh()->version);
    }

    public function test_a_teacher_never_decides_even_on_their_own_pair(): void
    {
        $t = $this->makeUser('subject_teacher');
        $this->assignTeacher($t, $this->y10, $this->physics);
        $this->row($this->y10, $this->physics, ['status' => 'submitted']);

        $this->actingAs($t)->post($this->url('approve', $this->y10, $this->physics), ['term_id' => $this->planTerm->id])->assertForbidden();
        $this->actingAs($t)->post($this->url('reject', $this->y10, $this->physics), ['term_id' => $this->planTerm->id, 'note' => 'a note that is long enough'])->assertForbidden();
        $this->assertSame(1, SchemeRow::where('status', 'submitted')->count());
    }

    public function test_a_homeroom_teacher_plans_only_the_subjects_assigned_to_them(): void
    {
        $h = $this->makeUser('homeroom_teacher');
        $this->assignTeacher($h, $this->y8, $this->makeSubject('English', 'lower_secondary'));

        $this->actingAs($h)->post($this->url('setup', $this->y8, $this->makeSubject('Science', 'lower_secondary')), ['term_id' => $this->planTerm->id])->assertForbidden();
        $this->actingAs($h)->post($this->url('setup', $this->y8, $this->makeSubject('English', 'lower_secondary')), ['term_id' => $this->planTerm->id])->assertRedirect();
    }

    public function test_assistants_and_parents_never_open_or_write(): void
    {
        $a = $this->makeUser('assistant_teacher');
        $this->assignTeacher($a, $this->y3, $this->makeSubject('English', 'primary'));
        $parent = $this->makeUser('parent');

        foreach ([$a, $parent] as $u) {
            $this->actingAs($u)->get('/planning')->assertForbidden();
            $this->actingAs($u)->get($this->url('', $this->y3, $this->makeSubject('English', 'primary')).'?term='.$this->planTerm->id)->assertForbidden();
            $this->actingAs($u)->post($this->url('setup', $this->y3, $this->makeSubject('English', 'primary')), ['term_id' => $this->planTerm->id])->assertForbidden();
        }
        $this->assertSame(0, SchemeRow::count());
    }

    public function test_a_head_acts_only_in_their_own_level(): void
    {
        $hp = $this->makeUser('head_of_primary', 'primary');
        $hs = $this->makeUser('head_of_secondary', 'igcse');
        $eng = $this->makeSubject('English', 'primary');
        $this->row($this->y3, $eng, ['status' => 'submitted']);
        $this->row($this->y10, $this->physics, ['status' => 'submitted']);

        $this->actingAs($hp)->post($this->url('approve', $this->y10, $this->physics), ['term_id' => $this->planTerm->id])->assertForbidden();
        $this->actingAs($hs)->post($this->url('approve', $this->y3, $eng), ['term_id' => $this->planTerm->id])->assertForbidden();
        $this->actingAs($hp)->post($this->url('approve', $this->y3, $eng), ['term_id' => $this->planTerm->id])->assertRedirect();
        $this->actingAs($hs)->post($this->url('approve', $this->y10, $this->physics), ['term_id' => $this->planTerm->id])->assertRedirect();
    }

    public function test_a_lower_secondary_deputy_is_refused_on_an_igcse_row_and_allowed_in_their_band(): void
    {
        $d = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $sci = $this->makeSubject('Science', 'lower_secondary');
        $this->row($this->y8, $sci, ['status' => 'submitted']);
        $igcse = $this->row($this->y10, $this->physics, ['status' => 'submitted']);

        $this->actingAs($d)->post($this->url('approve', $this->y10, $this->physics), ['term_id' => $this->planTerm->id])->assertForbidden();
        $this->actingAs($d)->get($this->url('', $this->y10, $this->physics).'?term='.$this->planTerm->id)->assertForbidden();
        $this->actingAs($d)->post("/planning/rows/{$igcse->id}/reopen", ['note' => 'long enough note'])->assertForbidden();
        $this->actingAs($d)->post($this->url('approve', $this->y8, $sci), ['term_id' => $this->planTerm->id])->assertRedirect();
        $this->assertSame('submitted', $igcse->fresh()->status);
        // A deputy reviews and approves; they do not write.
        $this->actingAs($d)->post($this->url('setup', $this->y8, $sci), ['term_id' => $this->planTerm->id])->assertForbidden();
    }

    public function test_a_term_of_another_year_or_a_bad_id_is_a_404(): void
    {
        $t = $this->makeUser('subject_teacher');
        $this->assignTeacher($t, $this->y10, $this->physics);
        $other = Term::factory()->create(['academic_year_id' => AcademicYear::factory()->create(['is_current' => false])->id]);

        foreach (['abc', '0', '-1', '1.5', (string) $other->id, '999999'] as $bad) {
            $this->actingAs($t)->get($this->url('', $this->y10, $this->physics)."?term={$bad}")->assertNotFound();
        }
        $this->actingAs($t)->post($this->url('setup', $this->y10, $this->physics), ['term_id' => $other->id])->assertNotFound();
        $this->actingAs($t)->get('/planning/schemes/999999/'.$this->physics->id)->assertNotFound();
    }

    public function test_the_list_shows_only_pairs_the_viewer_may_open(): void
    {
        $t = $this->makeUser('subject_teacher');
        $this->assignTeacher($t, $this->y10, $this->physics);
        $this->assignTeacher($this->makeUser('subject_teacher'), $this->y10, $this->maths);

        $page = $this->actingAs($t)->get('/planning?term='.$this->planTerm->id)->assertOk()->viewData('page')['props'];
        $this->assertSame([$this->physics->name], collect($page['pairs']['data'])->pluck('subject')->all());
    }
}
