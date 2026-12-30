<?php

namespace Tests\Feature\Homework;

use App\Modules\Core\Models\StudentSubject;
use App\Modules\Homework\Support\HomeworkTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8b: THE target rule that the staff count, the download check and the 7b portal read all share. */
class HomeworkTargetsTest extends TestCase
{
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
    }

    public function test_a_core_subject_reaches_every_active_pupil_of_the_class_and_nobody_else(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics', 'igcse');
        [$a, $b] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        $left = $this->enrolStudent($class, 'left');
        $elsewhere = $this->enrolStudent($this->classOf('Year 11'));
        $post = $this->postFor($class, $physics, $this->makeUser('subject_teacher'));

        $ids = HomeworkTargets::studentIds($class->id, $physics, $this->year->id)->pluck('students.id')->all();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids);
        $this->assertSame(2, HomeworkTargets::count($post));
        $this->assertTrue(HomeworkTargets::reaches($post, $a->id));
        $this->assertFalse(HomeworkTargets::reaches($post, $left->id));
        $this->assertFalse(HomeworkTargets::reaches($post, $elsewhere->id));
    }

    public function test_an_optional_subject_reaches_only_enrolled_pupils_and_nobody_when_none_are(): void
    {
        $class = $this->classOf('Year 10');
        $french = $this->makeSubject('French', 'igcse', optional: true);
        [$in, $out] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        $post = $this->postFor($class, $french, $this->makeUser('subject_teacher'));

        $this->assertSame(0, HomeworkTargets::count($post));
        StudentSubject::create(['student_id' => $in->id, 'subject_id' => $french->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id]);

        $this->assertSame([$in->id], HomeworkTargets::studentIds($class->id, $french, $this->year->id)->pluck('students.id')->all());
        $this->assertFalse(HomeworkTargets::reaches($post, $out->id));
    }

    public function test_the_staff_page_shows_the_count_and_zero_for_an_optional_subject_with_no_pupils(): void
    {
        $class = $this->classOf('Year 10');
        $french = $this->makeSubject('French', 'igcse', optional: true);
        $teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($teacher, $class, $french);
        $this->enrolStudent($class);
        $post = $this->postFor($class, $french, $teacher);

        $this->assertSame(0, $this->actingAs($teacher)->get(route('homework.show', $post))->assertOk()->viewData('page')['props']['visible_to']);
    }

    public function test_the_portal_read_for_a_pupil_agrees_with_the_class_rule_and_hides_withdrawn_posts(): void
    {
        $class = $this->classOf('Year 10');
        $other = $this->classOf('Year 11');
        $physics = $this->makeSubject('Physics', 'igcse');
        $french = $this->makeSubject('French', 'igcse', optional: true);
        $author = $this->makeUser('subject_teacher');
        $pupil = $this->enrolStudent($class);
        $core = $this->postFor($class, $physics, $author);
        $optionalMissing = $this->postFor($class, $french, $author);
        $withdrawn = $this->postFor($class, $physics, $author, ['status' => 'withdrawn']);
        $otherClass = $this->postFor($other, $physics, $author);

        $this->assertSame([$core->id], HomeworkTargets::postsForStudent($pupil->id)->pluck('id')->all());

        StudentSubject::create(['student_id' => $pupil->id, 'subject_id' => $french->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id]);
        $seen = HomeworkTargets::postsForStudent($pupil->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$core->id, $optionalMissing->id], $seen);
        $this->assertNotContains($withdrawn->id, $seen);
        $this->assertNotContains($otherClass->id, $seen);
        foreach ([$core, $optionalMissing] as $post) {
            $this->assertTrue(HomeworkTargets::reaches($post, $pupil->id), 'the staff rule and the portal rule must agree');
        }
    }
}
