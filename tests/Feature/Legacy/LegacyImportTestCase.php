<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\TargetGuard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Database\Seeders\YearGroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\LegacyFixture;
use Tests\TestCase;

abstract class LegacyImportTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $actor;

    protected string $reviewDir;

    protected string $xlsx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SectionSeeder::class, RolesAndPermissionsSeeder::class, YearGroupSeeder::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actor = User::factory()->create(['email' => 'import.admin@school.test']);
        $this->actor->assignRole(Role::findByName('super_admin'));
        // The suite runs on amis_v2_test, which the real guard refuses; tests lift the deny list in-process only.
        config(['legacy.denied_targets' => []]);
        LegacyFixture::connect();
        LegacyFixture::baseV1();
        LegacyFixture::fillers(30);
        $this->reviewDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'legacy-review-'.uniqid();
        $this->xlsx = sys_get_temp_dir().DIRECTORY_SEPARATOR.'primary-'.uniqid().'.xlsx';
    }

    protected function tearDown(): void
    {
        LegacyFixture::drop();
        foreach (glob($this->reviewDir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->reviewDir);
        @unlink($this->xlsx);
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $opts
     * @return array{0: int, 1: string} */
    protected function v1(string $step, bool $apply = false, array $opts = []): array
    {
        return $this->exec('legacy:import-v1', $step, $apply, $opts);
    }

    protected function primary(string $step, bool $apply = false, array $opts = []): array
    {
        if (! is_file($this->xlsx)) {
            LegacyFixture::workbook($this->xlsx);
        }

        return $this->exec('legacy:import-primary', $step, $apply, $opts + ['--file' => $this->xlsx]);
    }

    private function exec(string $cmd, string $step, bool $apply, array $opts): array
    {
        $args = $opts + ['--step' => $step, '--actor' => $this->actor->email, '--confirm-target' => TargetGuard::connectedDatabase(), '--review-dir' => $this->reviewDir];
        if ($apply) {
            $args['--apply'] = true;
        }
        $out = new BufferedOutput;
        $code = Artisan::call($cmd, $args, $out);

        return [$code, $out->fetch()];
    }

    /** @return array<string, int> */
    protected function snapshot(): array
    {
        $out = [];
        foreach (['users', 'students', 'student_enrollments', 'guardians', 'guardian_student', 'classes', 'academic_years', 'terms', 'level_terms', 'legacy_id_map', 'audit_events', 'model_has_roles', 'model_has_permissions'] as $t) {
            $out[$t] = DB::table($t)->count();
        }

        return $out;
    }

    /** Runs the v1 steps that every student test needs. */
    protected function v1Foundation(): void
    {
        $this->v1('structure,terms', true);
    }

    protected function signedStaffFile(array $decisions): string
    {
        $this->v1('staff');
        $src = $this->reviewDir.'/staff-review.csv';
        $lines = file($src, FILE_IGNORE_NEW_LINES);
        $h = fopen($src, 'rb');
        fgets($h);
        $cols = fgetcsv($h);
        $rows = [];
        while (($r = fgetcsv($h)) !== false) {
            $rows[] = array_combine($cols, $r);
        }
        fclose($h);
        // Tests name a row by the key the step builds; the file shows the display key.
        $byDisplay = [];
        foreach ($decisions as $k => $v) {
            if (str_contains($k, '|')) {
                [$kind, $key] = explode('|', $k, 2);
                $byDisplay[$kind.'|'.ReviewFile::displayKey($kind, $key)] = $v;
            }
        }
        $decisions += $byDisplay;
        $path = $this->reviewDir.'/signed.csv';
        $o = fopen($path, 'wb');
        fwrite($o, $lines[0]."\n");
        fputcsv($o, $cols);
        foreach ($rows as $row) {
            $row['decision'] = $decisions[$row['kind']] ?? ($decisions[$row['kind'].'|'.$row['key']] ?? '');
            fputcsv($o, $row);
        }
        fclose($o);

        return $path;
    }

    /**
     * Writes a signed copy of a review file the dry run made. $decisions: display key => decision, or KIND => decision for every row of that kind.
     *
     * @param  array<string, string>  $decisions
     */
    protected function sign(string $name, array $decisions): string
    {
        $file = ReviewFile::read($this->reviewDir.'/'.$name);
        $path = $this->reviewDir.'/signed-'.$name;
        $h = fopen($path, 'wb');
        fwrite($h, "# plan-hash={$file['hash']}\n");
        fputcsv($h, array_keys($file['rows'][0] ?? array_fill_keys(['kind', 'key', 'legacy_id', 'name', 'email', 'proposal', 'flags', 'decision'], '')));
        foreach ($file['rows'] as $row) {
            $row['decision'] = $decisions[$row['key']] ?? $decisions[$row['kind']] ?? $row['decision'];
            fputcsv($h, $row);
        }
        fclose($h);

        return $path;
    }
}
