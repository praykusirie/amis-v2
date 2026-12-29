<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use Database\Seeders\Demo\DemoCheck;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoGuard;
use Database\Seeders\Demo\DemoPeople;
use Database\Seeders\Demo\DemoRecords;
use Database\Seeders\Demo\DemoSchool;
use Database\Seeders\Demo\DemoTerm1;
use Database\Seeders\Demo\DemoTerm2;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * A whole fake school for the test site and local amis_v2. Not part of DatabaseSeeder or any migration.
 * One transaction: it finishes or leaves nothing. A second run does nothing. Output is counts only.
 */
class DemoDataSeeder extends Seeder
{
    private const COUNTED = [
        'classes', 'subjects', 'users', 'staff_profiles', 'students', 'student_enrollments', 'guardians', 'guardian_student',
        'class_staff', 'teacher_assignments', 'student_subjects', 'school_closures', 'daily_attendance', 'daily_attendance_trash',
        'report_attendance', 'numeric_scores', 'cpa_ratings', 'skill_ratings', 'report_comments', 'subject_comments',
        'result_releases', 'result_snapshots', 'result_corrections', 'report_card_terms', 'student_leave_requests', 'saved_views',
        'report_assets', 'model_has_roles', 'user_sections', 'audit_events',
    ];

    public function run(): void
    {
        $password = config('demo.user_password');
        $database = DemoGuard::connectedDatabase();
        $this->say("database: {$database}");
        DemoGuard::assertTarget(app()->environment(), $database, $password);

        if (User::where('email', DemoPeople::ADMIN_EMAIL)->exists()) {
            $this->say('already seeded: nothing was changed.');

            return;
        }
        DemoGuard::assertNoRealPupils();

        ini_set('memory_limit', '512M');
        set_time_limit(0);
        $queue = config('queue.default');
        // The release jobs must run here and now.
        config(['queue.default' => 'sync']);
        $context = new DemoContext(config('demo.profile') === 'small' ? DemoSchool::small() : DemoSchool::full());
        $started = microtime(true);

        try {
            DB::transaction(fn () => $this->seed($context, (string) $password));
        } catch (Throwable $e) {
            Storage::disk('private')->delete($context->files);
            throw $e;
        } finally {
            Carbon::setTestNow();
            config(['queue.default' => $queue]);
        }

        foreach (self::COUNTED as $table) {
            $this->say(sprintf('%-24s %d', $table, DB::table($table)->count()));
        }
        $this->say(sprintf('done in %d s', (int) (microtime(true) - $started)));
    }

    private function seed(DemoContext $context, string $password): void
    {
        $this->callSilent(DatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DemoGuard::assertFirstTermIsCurrent();
        $context->year = AcademicYear::where('is_current', true)->firstOrFail();

        Carbon::setTestNow('2026-08-03 08:00:00');
        (new DemoPeople($context, $password))->run();
        $records = new DemoRecords($context);
        (new DemoTerm1($context, $records))->run();
        (new DemoTerm2($context, $records))->run();

        $check = app()->make(DemoCheck::class, ['c' => $context])->run();
        $this->say("self-check: {$check['releases']} sections released by the release job; {$check['results']} frozen results of {$check['pupils']} pupils equal the calculation.");
    }

    private function say(string $line): void
    {
        $this->command?->line($line);
    }
}
