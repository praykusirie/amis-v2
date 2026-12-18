<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Output\BufferedOutput;

/** [13b B8] legacy:set-test-password guards. */
class SetTestPasswordTest extends LegacyImportTestCase
{
    private const PASSWORD = 'Correct-Horse-Battery-9';

    private function run2(array $opts): array
    {
        $args = $opts + ['--actor' => $this->actor->email, '--confirm-target' => TargetGuard::connectedDatabase()];
        $out = new BufferedOutput;
        $code = $this->app->make(Kernel::class)->call('legacy:set-test-password', $args, $out);

        return [$code, $out->fetch()];
    }

    private function local(): void
    {
        $this->app['env'] = 'local';
    }

    public function test_it_refuses_outside_a_local_environment(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        foreach (['production', 'testing', 'staging'] as $env) {
            $this->app['env'] = $env;
            [$code, $out] = $this->run2(['--ids' => (string) $user->id]);
            $this->assertSame(1, $code);
            $this->assertStringContainsString('REFUSED NOT_LOCAL_ENVIRONMENT', $out);
        }
        $this->assertFalse(Hash::check(self::PASSWORD, (string) $user->fresh()->password));
    }

    public function test_it_refuses_a_database_host_that_is_not_this_computer(): void
    {
        $this->local();
        config(['database.connections.'.config('database.default').'.host' => 'db.example.test']);
        $user = User::factory()->create();

        [, $out] = $this->run2(['--ids' => (string) $user->id]);

        $this->assertStringContainsString('REFUSED DATABASE_HOST_NOT_LOCAL', $out);
    }

    public function test_it_needs_ids_and_takes_at_most_ten(): void
    {
        $this->local();
        $users = User::factory()->count(11)->create();

        [, $none] = $this->run2([]);
        [, $many] = $this->run2(['--ids' => $users->pluck('id')->implode(',')]);

        $this->assertStringContainsString('REFUSED IDS_REQUIRED', $none);
        $this->assertStringContainsString('REFUSED TOO_MANY_IDS', $many);
    }

    public function test_it_refuses_a_wrong_target_a_missing_user_and_a_non_admin_actor(): void
    {
        $this->local();
        $user = User::factory()->create();
        [, $target] = $this->run2(['--ids' => (string) $user->id, '--confirm-target' => 'something_else']);
        [, $missing] = $this->run2(['--ids' => '999999']);
        [, $actor] = $this->run2(['--ids' => (string) $user->id, '--actor' => $user->email]);

        $this->assertStringContainsString('REFUSED', $target);
        $this->assertStringContainsString('REFUSED USER_MISSING', $missing);
        $this->assertStringContainsString('REFUSED ACTOR_NOT_ALLOWED', $actor);
    }

    public function test_it_sets_a_hashed_password_without_activating_printing_or_auditing_it(): void
    {
        $this->local();
        $user = User::factory()->create(['is_active' => false]);
        $untouched = User::factory()->create();
        $oldHash = $untouched->password;

        // The Kernel call has no terminal to type in: the hidden prompt answers from the test.
        $this->artisan('legacy:set-test-password', ['--ids' => (string) $user->id, '--actor' => $this->actor->email, '--confirm-target' => TargetGuard::connectedDatabase()])
            ->expectsQuestion('Password for these accounts (not shown)', self::PASSWORD)
            ->doesntExpectOutputToContain(self::PASSWORD)
            ->expectsOutputToContain('password set on 1 account(s)')
            ->assertSuccessful();

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $fresh->password));
        $this->assertFalse((bool) $fresh->is_active, 'not activated');
        $this->assertSame($oldHash, $untouched->fresh()->password);
        $audit = DB::table('audit_events')->where('action', 'legacy.test_password_set')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString(self::PASSWORD, json_encode($audit));
        $this->assertStringNotContainsString(substr((string) $fresh->password, 0, 20), json_encode($audit));
    }

    public function test_a_short_password_is_refused_and_nothing_changes(): void
    {
        $this->local();
        $user = User::factory()->create();
        $old = $user->password;

        $this->artisan('legacy:set-test-password', ['--ids' => (string) $user->id, '--actor' => $this->actor->email, '--confirm-target' => TargetGuard::connectedDatabase()])
            ->expectsQuestion('Password for these accounts (not shown)', 'short')
            ->expectsOutputToContain('REFUSED PASSWORD_TOO_SHORT')
            ->assertFailed();

        $this->assertSame($old, $user->fresh()->password);
    }
}
