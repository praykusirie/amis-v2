<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\LegacyFixture;

/** [13b B8] legacy:activate-staff */
class ActivateStaffTest extends LegacyImportTestCase
{
    /** @return array{0: int, 1: string} */
    private function activate(string $only, bool $apply = false, array $opts = []): array
    {
        $args = $opts + ['--only' => $only, '--actor' => $this->actor->email, '--confirm-target' => TargetGuard::connectedDatabase()];
        if ($only === 'primary') {
            $args += ['--file' => $this->xlsx];
        }
        if ($apply) {
            $args['--apply'] = true;
            $args += ['--ids' => User::where('id', '!=', $this->actor->id)->pluck('id')->implode(',')];
        }
        $out = new BufferedOutput;

        return [Artisan::call('legacy:activate-staff', $args, $out), $out->fetch()];
    }

    private function importV1Staff(): void
    {
        $this->v1Foundation();
        $this->v1('staff', true, ['--sign-off' => $this->signedStaffFile(['MERGE' => 'yes'])]);
    }

    public function test_dry_run_changes_nothing_and_says_what_it_would_do(): void
    {
        $this->importV1Staff();
        $before = $this->snapshot();

        [$code, $out] = $this->activate('v1');

        $this->assertSame(0, $code);
        $this->assertStringStartsWith('TARGET '.TargetGuard::connectedDatabase().'   MODE dry-run   SOURCE v1', $out);
        $this->assertStringContainsString('ACTIVATE ', $out);
        $this->assertMatchesRegularExpression('/expected after apply: \d+ account\(s\) activated/', $out);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, User::where('id', '!=', $this->actor->id)->where('is_active', true)->count());
    }

    public function test_apply_activates_source_active_accounts_only_sets_no_password_and_sends_no_mail(): void
    {
        $this->importV1Staff();
        Mail::fake();
        $hashes = User::pluck('password', 'id')->all();

        $this->activate('v1', true);

        $this->assertTrue(User::where('email', 'officer@school.test')->firstOrFail()->is_active);
        $this->assertFalse(User::where('email', 'inna@school.test')->firstOrFail()->is_active, 'inactive in the source');
        $this->assertSame($hashes, User::pluck('password', 'id')->all());
        Mail::assertNothingSent();
        $this->assertSame(1, DB::table('audit_events')->where('action', 'legacy.staff_activated')->count(), 'one audit event per chunk');
    }

    public function test_a_rerun_is_quiet_and_an_account_deactivated_in_v2_is_never_reactivated(): void
    {
        $this->importV1Staff();
        $this->activate('v1', true);
        $user = User::where('email', 'officer@school.test')->firstOrFail();
        $user->forceFill(['is_active' => false])->save();
        AuditService::log($this->actor, 'staff.deactivated', User::class, $user->id, ['is_active' => true], ['is_active' => false]);
        $before = $this->snapshot();

        [, $out] = $this->activate('v1', true);

        $this->assertStringContainsString('DEACTIVATED_IN_V2', $out);
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('expected after apply: 0 account(s)', $out);
    }

    public function test_ids_limit_the_run_and_a_merged_duplicate_follows_its_keeper(): void
    {
        $this->importV1Staff();
        $keeper = User::where('email', 'ms.malkia@school.test')->firstOrFail();

        [, $out] = $this->activate('v1', true, ['--ids' => (string) $keeper->id]);

        $this->assertTrue($keeper->fresh()->is_active);
        $this->assertSame(1, User::where('id', '!=', $this->actor->id)->where('is_active', true)->count());
        $this->assertStringNotContainsString('SOURCE_INACTIVE', $out);
    }

    public function test_primary_accounts_follow_the_active_column_of_the_sheet(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Staff'][2][7] = 'FALSE';
        $tabs['Staff'][3][2] = 'FALSE';
        LegacyFixture::workbook($this->xlsx, $tabs);
        $this->primary('staff', true);

        [, $out] = $this->activate('primary', true);

        $this->assertTrue(User::where('email', 'alice@school.test')->firstOrFail()->is_active);
        $this->assertFalse(User::where('email', 'cpa@school.test')->firstOrFail()->is_active);
        $this->assertStringContainsString('SOURCE_INACTIVE 1', $out);
        foreach (['alice@school.test', 'cpa@school.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
    }

    public function test_it_refuses_without_confirm_target_a_bad_actor_or_an_unknown_source(): void
    {
        $out = new BufferedOutput;
        $this->assertSame(1, Artisan::call('legacy:activate-staff', ['--only' => 'v1', '--actor' => $this->actor->email], $out));
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISSING', $out->fetch());

        [$code, $text] = $this->activate('everything');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED ONLY_MISSING_OR_UNKNOWN', $text);

        $this->actor->forceFill(['is_active' => false])->save();
        [$code, $text] = $this->activate('v1', true);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED ACTOR_NOT_ALLOWED', $text);
    }

    public function test_apply_needs_the_ids_so_an_account_nobody_named_is_never_switched_on(): void
    {
        $this->importV1Staff();
        $out = new BufferedOutput;

        $code = Artisan::call('legacy:activate-staff', ['--only' => 'v1', '--apply' => true, '--actor' => $this->actor->email, '--confirm-target' => TargetGuard::connectedDatabase()], $out);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED IDS_REQUIRED_FOR_APPLY', $out->fetch());
        $this->assertSame(1, User::where('is_active', true)->count(), 'only the actor');
    }
}
