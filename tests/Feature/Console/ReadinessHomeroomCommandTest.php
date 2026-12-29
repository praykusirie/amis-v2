<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class ReadinessHomeroomCommandTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    public function test_it_counts_homeroom_teachers_without_an_assignment_and_prints_no_names(): void
    {
        $this->worldSetUp();
        $physics = $this->makeSubject('Physics');
        $withSubject = $this->makeUser('homeroom_teacher', 'igcse');
        $withSubject->update(['name' => 'Zed Visible']);
        $this->makeHomeroom($withSubject, $this->classOf('Year 10'));
        $this->assignTeacher($withSubject, $this->classOf('Year 10'), $physics);
        $without = $this->makeUser('homeroom_teacher', 'igcse');
        $without->update(['name' => 'Yan Hidden']);
        $this->makeHomeroom($without, $this->classOf('Year 11'));
        $primary = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($primary, $this->classOf('Year 3'));

        $this->artisan('readiness:homeroom-without-assignments')
            ->expectsOutputToContain('Secondary homeroom teachers: 2')
            ->expectsOutputToContain('with at least one subject assignment this year: 1')
            ->expectsOutputToContain('with NO subject assignment (can only view marks): 1')
            ->expectsOutputToContain('Secondary classes whose homeroom teacher has no assignment: 1')
            ->doesntExpectOutputToContain('Zed')
            ->doesntExpectOutputToContain('Yan')
            ->assertSuccessful();
    }

    public function test_it_says_so_when_no_year_is_current(): void
    {
        $this->artisan('readiness:homeroom-without-assignments')->assertFailed();
    }
}
