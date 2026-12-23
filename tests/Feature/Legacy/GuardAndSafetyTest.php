<?php

namespace Tests\Feature\Legacy;

use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\LegacyFixture;

class GuardAndSafetyTest extends LegacyImportTestCase
{
    public function test_the_real_guard_refuses_the_test_database_even_when_confirmed(): void
    {
        // A parallel run connects to amis_v2_test_<n>, so the database in use joins the real list.
        config(['legacy.denied_targets' => [...TargetGuard::DENIED, strtolower(TargetGuard::connectedDatabase())]]);
        $before = $this->snapshot();

        [$code, $out] = $this->v1('structure', true);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED TARGET_NOT_ALLOWED', $out);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_it_refuses_without_or_with_a_wrong_confirm_target(): void
    {
        $out = new BufferedOutput;
        $base = ['--step' => 'structure', '--actor' => $this->actor->email];
        $this->assertSame(1, Artisan::call('legacy:import-v1', $base, $out));
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISSING', $out->fetch());
        $this->assertSame(1, Artisan::call('legacy:import-v1', $base + ['--confirm-target' => 'amis_v2_real'], $out));
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISMATCH', $out->fetch());
    }

    public function test_the_guard_names_every_denied_database(): void
    {
        foreach (['amis_v2', 'amis_v2_test', 'AMIS_LEGACY'] as $name) {
            config(['legacy.denied_targets' => TargetGuard::DENIED]);
            try {
                TargetGuard::check($name, $name);
                $this->fail("{$name} was allowed");
            } catch (LegacyRefused $e) {
                $this->assertSame('TARGET_NOT_ALLOWED', $e->reason);
            }
        }
        $this->assertSame('amis_v2_real', TargetGuard::check('amis_v2_real', 'amis_v2_real'));
    }

    public function test_it_prints_the_target_first_and_defaults_to_a_dry_run(): void
    {
        [, $out] = $this->v1('structure');

        $this->assertStringStartsWith('TARGET '.TargetGuard::connectedDatabase().'   MODE dry-run', $out);
    }

    public function test_actor_must_be_an_active_super_admin(): void
    {
        $this->actor->update(['is_active' => false]);
        [$code, $out] = $this->v1('structure');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED ACTOR_NOT_ALLOWED', $out);

        $this->actor->update(['is_active' => true]);
        $this->actor->syncRoles(['subject_teacher']);
        [, $out] = $this->v1('structure');
        $this->assertStringContainsString('REFUSED ACTOR_NOT_ALLOWED', $out);
    }

    public function test_unknown_step_is_refused(): void
    {
        [$code, $out] = $this->v1('structure,bogus');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED STEP_MISSING_OR_UNKNOWN', $out);
    }

    public function test_the_legacy_connection_is_only_ever_read(): void
    {
        $this->v1Foundation();
        $statements = [];
        DB::connection('legacy')->listen(function ($q) use (&$statements) {
            if ($q->connectionName === 'legacy') {
                $statements[] = strtolower(ltrim($q->sql));
            }
        });

        $this->v1('structure,terms,staff,students,guardians');
        $this->v1('students,guardians', true);
        LegacyFixture::workbook($this->xlsx);
        $this->primary('structure');

        $this->assertNotEmpty($statements);
        foreach ($statements as $sql) {
            $this->assertTrue(str_starts_with($sql, 'select'), "non-select on legacy: {$sql}");
        }
    }

    public function test_review_dir_inside_the_repo_is_refused(): void
    {
        [$code, $out] = $this->v1('staff', false, ['--review-dir' => base_path('storage/legacy-review')]);

        $this->assertStringContainsString('REFUSED REVIEW_DIR_INSIDE_REPO', $out);
        $this->assertSame(1, $code);
        $this->assertDirectoryDoesNotExist(base_path('storage/legacy-review'));
    }

    public function test_nothing_is_mailed_and_the_audit_label_is_legacy_import(): void
    {
        Notification::fake();
        Mail::fake();
        $this->v1Foundation();
        $this->v1('staff', true, ['--sign-off' => $this->signedStaffFile(['MERGE' => 'yes', 'SUPER_ADMIN' => 'skip'])]);

        Notification::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertGreaterThan(0, DB::table('audit_events')->where('actor_name', 'legacy import')->count());
        $this->assertSame(0, DB::table('audit_events')->where('actor_name', $this->actor->name)->count());
    }
}
