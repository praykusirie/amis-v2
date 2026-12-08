<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/settings/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create(['name' => 'Old Name', 'email' => 'unchanged@example.com']);

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        // R7 / Q3: email is not self-editable, must remain unchanged.
        $this->assertSame('unchanged@example.com', $user->email);
    }

    public function test_email_field_in_profile_patch_is_ignored()
    {
        $user = User::factory()->create(['email' => 'original@example.com']);

        $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'New Name',
            'email' => 'hacker@example.com',
        ]);

        $this->assertSame('original@example.com', $user->fresh()->email);
    }

    public function test_delete_settings_profile_route_is_removed()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->delete('/settings/profile', [
            'password' => 'password',
        ]);

        // Route was removed in task 1.3 (R6 / Q4): no self-delete.
        $this->assertContains($response->status(), [404, 405]);
    }
}
