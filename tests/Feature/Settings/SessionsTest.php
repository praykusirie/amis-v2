<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 7a-3: a user sees and ends only their OWN other sessions; the page never carries an IP, a session id or the raw user agent. */
class SessionsTest extends TestCase
{
    use RefreshDatabase;

    private const AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function row(string $id, ?User $user, string $agent = self::AGENT): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user?->id, 'ip_address' => '203.0.113.9', 'user_agent' => $agent, 'payload' => '', 'last_activity' => time() - 60]);
    }

    private function parent(): User
    {
        $user = User::factory()->create();
        $user->assignRole('parent');

        return $user;
    }

    public function test_the_list_holds_only_my_sessions_with_a_device_label_and_nothing_sensitive(): void
    {
        $me = $this->parent();
        $other = User::factory()->create();
        $this->row('mine-one', $me);
        $this->row('mine-two', $me, 'Mozilla/5.0 (Linux; Android 14) Mobile Safari/537.36 Chrome/120.0');
        $this->row('theirs-one', $other, 'Mozilla/5.0 (Macintosh) Firefox/121.0');

        $res = $this->actingAs($me)->get(route('settings.sessions.index'))->assertOk();
        $props = $res->viewData('page')['props'];
        $labels = array_column($props['sessions'], 'device');

        $this->assertTrue($props['supported']);
        $this->assertContains('Chrome on Windows', $labels);
        $this->assertContains('Chrome on Android', $labels);
        $this->assertNotContains('Firefox on macOS', $labels, 'another user\'s session');
        foreach ($props['sessions'] as $s) {
            $this->assertSame(['device', 'last_active', 'current'], array_keys($s));
        }
        $json = json_encode($props['sessions']);
        foreach (['203.0.113.9', 'Mozilla', 'mine-one', 'mine-two', 'theirs-one'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    public function test_signing_out_other_devices_removes_only_my_other_rows_and_is_audited_with_a_count(): void
    {
        $me = $this->parent();
        $other = User::factory()->create();
        $this->row('mine-one', $me);
        $this->row('mine-two', $me);
        $this->row('theirs-one', $other);

        $this->actingAs($me)->withSession(['auth.password_confirmed_at' => time()])->delete(route('settings.sessions.destroy-others'))->assertRedirect();

        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['mine-one', 'mine-two'])->count());
        $this->assertSame(1, DB::table('sessions')->where('id', 'theirs-one')->count());
        $event = AuditEvent::where('action', 'session.others_signed_out')->firstOrFail();
        $this->assertSame($me->id, $event->actor_id);
        $this->assertSame(['count' => 2], $event->after_json);
    }

    public function test_it_needs_a_recent_password_confirmation(): void
    {
        $me = $this->parent();
        $this->row('mine-one', $me);

        $this->actingAs($me)->delete(route('settings.sessions.destroy-others'))->assertRedirect(route('password.confirm'));

        $this->assertSame(1, DB::table('sessions')->where('id', 'mine-one')->count());
        $this->assertSame(0, AuditEvent::where('action', 'session.others_signed_out')->count());
    }

    public function test_it_is_throttled_to_six_a_minute(): void
    {
        $me = $this->parent();
        foreach (range(1, 6) as $i) {
            $this->actingAs($me)->withSession(['auth.password_confirmed_at' => time()])->delete(route('settings.sessions.destroy-others'))->assertRedirect();
        }

        $this->actingAs($me)->withSession(['auth.password_confirmed_at' => time()])->delete(route('settings.sessions.destroy-others'))->assertStatus(429);
    }

    public function test_a_parent_only_account_can_open_the_page_and_without_the_database_driver_the_list_is_off(): void
    {
        $me = $this->parent();
        $this->actingAs($me)->get(route('settings.sessions.index'))->assertOk();

        config(['session.driver' => 'array']);
        $props = $this->actingAs($me)->get(route('settings.sessions.index'))->assertOk()->viewData('page')['props'];
        $this->assertFalse($props['supported']);
        $this->actingAs($me)->withSession(['auth.password_confirmed_at' => time()])->delete(route('settings.sessions.destroy-others'))->assertNotFound();
    }
}
