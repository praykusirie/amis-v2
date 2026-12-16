<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FormRequestMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    public function test_class_form_asks_for_a_year_group_in_plain_language(): void
    {
        $this->actingAs($this->userWith('classes.view', 'classes.manage'))
            ->post(route('classes.store'), ['stream' => 'A'])
            ->assertSessionHasErrors(['year_group_id' => 'Choose a year group.']);
    }

    public function test_class_form_explains_a_bad_stream(): void
    {
        $this->actingAs($this->userWith('classes.view', 'classes.manage'))
            ->post(route('classes.store'), ['year_group_id' => 1, 'stream' => 'A B!'])
            ->assertSessionHasErrors(['stream' => 'Use letters and numbers only, for example A.']);
    }

    public function test_year_group_form_asks_for_a_section_in_plain_language(): void
    {
        $this->actingAs($this->userWith('year_groups.view', 'year_groups.manage'))
            ->post(route('year-groups.store'), ['name' => 'Year 7'])
            ->assertSessionHasErrors(['section_id' => 'Choose a section.']);
    }

    public function test_student_form_asks_for_a_class_in_plain_language(): void
    {
        $this->actingAs($this->userWith('students.view', 'students.add'))
            ->post(route('students.store'), ['first_name' => 'Ada'])
            ->assertSessionHasErrors(['class_id' => 'Choose a class.']);
    }
}
