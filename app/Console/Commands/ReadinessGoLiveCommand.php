<?php

namespace App\Console\Commands;

use App\Modules\Core\Support\SchoolProfile;
use App\Modules\Reporting\Models\ReportCard;
use Database\Seeders\ReportingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Read-only go-live check. Prints OK / WARN / FAIL lines with COUNTS, key names and booleans only: no person's name, e-mail, phone,
 * pupil data or secret ever leaves it, so the output is safe to paste into a chat. It writes nothing (no row, no file).
 */
class ReadinessGoLiveCommand extends Command
{
    protected $signature = 'readiness:go-live';

    protected $description = 'Read-only go-live check: OK / WARN / FAIL lines, counts only (safe to paste)';

    /** role => permissions it must hold (the owner's by-hand switches; see docs/release-checklist-2027-01.md section c). */
    private const EXPECTED_ON = [
        'admin' => ['roles.manage', 'reports.approve', 'reports.templates.manage', 'examinations.windows.manage', 'staff.permissions.grant_below', 'attendance.daily.manage', 'planning.view', 'planning.manage', 'planning.approve', 'parents.manage'],
        'head_of_primary' => ['reports.approve', 'reports.templates.manage', 'examinations.windows.manage', 'examinations.review', 'staff.permissions.grant_below', 'attendance.daily.manage', 'planning.view', 'planning.manage', 'planning.approve', 'parents.manage'],
        'head_of_secondary' => ['reports.approve', 'reports.templates.manage', 'examinations.windows.manage', 'staff.permissions.grant_below', 'attendance.daily.manage', 'planning.view', 'planning.manage', 'planning.approve', 'parents.manage'],
        'deputy_lower_secondary' => ['reports.approve', 'examinations.windows.manage', 'staff.permissions.grant_below', 'attendance.daily.manage', 'planning.view', 'planning.approve', 'parents.manage'],
        'deputy_upper_secondary' => ['reports.approve', 'examinations.windows.manage', 'staff.permissions.grant_below', 'attendance.daily.manage', 'planning.view', 'planning.approve', 'parents.manage'],
        'homeroom_teacher' => ['planning.view', 'planning.manage'],
        'subject_teacher' => ['planning.view', 'planning.manage'],
        'print_coordinator' => ['examinations.print', 'examinations.edit_copies'],
        'admission_officer' => ['parents.manage'],
    ];

    /** role => permissions it must NOT hold. */
    private const EXPECTED_OFF = ['accountant' => ['parents.manage'], 'assistant_teacher' => ['planning.view', 'planning.manage']];

    private int $fails = 0;

    public function handle(): int
    {
        $this->line('AMIS go-live readiness (read-only, counts only)');
        if (! Schema::hasTable('migrations')) {
            $this->report('FAIL', 'the database has no migrations table: wrong database or nothing migrated yet');

            return self::FAILURE;
        }

        $this->migrations();
        $this->terms();
        $this->assignments();
        $this->homerooms();
        $this->accounts();
        $this->roles();
        $this->content();
        $this->platform();
        $this->portalAndExams();
        $this->heldCards();

        $this->line($this->fails === 0 ? 'Result: nothing blocks go-live (read the WARN lines).' : "Result: {$this->fails} FAIL line(s). Fix them before go-live.");

        return $this->fails === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function report(string $level, string $text): void
    {
        if ($level === 'FAIL') {
            $this->fails++;
        }
        $this->line(str_pad($level, 5).' '.$text);
    }

    private function migrations(): void
    {
        $files = collect(glob(database_path('migrations/*.php')))->map(fn (string $f) => basename($f, '.php'));
        $ran = DB::table('migrations')->pluck('migration');
        $pending = $files->diff($ran)->count();
        $this->report($pending === 0 ? 'OK' : 'FAIL', $pending === 0 ? 'all '.$files->count().' migrations applied' : "{$pending} migration(s) not applied: run php artisan migrate --force");
    }

    private function terms(): void
    {
        if (! Schema::hasTable('current_level_terms')) {
            $this->report('FAIL', 'current_level_terms table is missing');

            return;
        }
        // Compared in school time: at 01:00 on Monday in Dar es Salaam it is still Sunday in UTC.
        $today = Carbon::now('Africa/Dar_es_Salaam')->toDateString();
        foreach (['primary', 'secondary'] as $level) {
            $row = DB::table('current_level_terms as c')
                ->join('level_terms as lt', 'lt.id', '=', 'c.level_term_id')
                ->join('terms as t', 't.id', '=', 'lt.term_id')
                ->where('c.level', $level)
                ->first(['lt.id', 't.name', 't.start_date', 't.end_date', 'lt.status']);
            if ($row === null) {
                $this->report('FAIL', "no current term set for {$level}");

                continue;
            }
            $text = "{$level}: current term {$row->name}, {$row->start_date} to {$row->end_date}, {$row->status}";
            if ($row->end_date < $today || $row->start_date > $row->end_date || $row->status === 'closed') {
                $this->report('FAIL', $text.' (over, closed or impossible: switch to the new term)');
            } elseif ($row->start_date > Carbon::parse($today)->addDays(7)->toDateString()) {
                $this->report('WARN', $text.' (starts more than a week from now)');
            } else {
                $this->report('OK', $text);
            }
            $links = DB::table('level_term_schemes')->where('level_term_id', $row->id)->count();
            $this->report($links > 0 ? 'OK' : 'FAIL', $links > 0
                ? "{$level}: {$links} assessment scheme link(s) on the current term"
                : "{$level}: no assessment scheme linked to the current term (run php artisan assessment:create-term-links)");
        }
        $years = DB::table('academic_years')->where('is_current', true)->count();
        $this->report($years === 1 ? 'OK' : 'FAIL', $years === 1 ? 'one current academic year' : "{$years} current academic years (must be exactly 1)");
    }

    private function assignments(): void
    {
        $year = DB::table('academic_years')->where('is_current', true)->value('id');
        if ($year === null) {
            return;
        }
        $active = DB::table('classes')->where('is_active', true)->count();
        $without = DB::table('classes')->where('is_active', true)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('teacher_assignments as ta')->whereColumn('ta.class_id', 'classes.id')->where('ta.academic_year_id', $year))
            ->count();
        $this->report($without === 0 ? 'OK' : 'WARN', "{$without} of {$active} active classes have no teacher assignment this year");
    }

    private function homerooms(): void
    {
        $buffer = new BufferedOutput;
        $code = Artisan::call('readiness:homeroom-without-assignments', [], $buffer);
        $text = $buffer->fetch();
        if ($code !== 0) {
            $this->report('WARN', 'homeroom check could not run (no current academic year?)');

            return;
        }
        preg_match('/with NO subject assignment[^:]*: (\d+)/', $text, $m);
        $n = (int) ($m[1] ?? 0);
        $this->report($n === 0 ? 'OK' : 'WARN', "{$n} secondary homeroom teacher(s) have no subject assignment (they can only view marks)");
    }

    private function accounts(): void
    {
        $noRole = DB::table('users')->where('is_active', true)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('model_has_roles as m')->whereColumn('m.model_id', 'users.id')->where('m.model_type', 'App\\Models\\User'))
            ->count();
        $this->report($noRole === 0 ? 'OK' : 'WARN', "{$noRole} active account(s) have no role");

        foreach (['heads and deputies' => ['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'], 'print coordinators' => ['print_coordinator']] as $label => $roles) {
            $n = $this->usersWithRole($roles)->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('user_sections as s')->whereColumn('s.user_id', 'users.id'))->count();
            $this->report($n === 0 ? 'OK' : 'WARN', "{$n} active {$label} account(s) have no section");
        }

        $demo = DB::table('users')->where('email', 'like', '%@example.test')->count();
        $marker = file_exists(base_path('.demo-pending'));
        $this->report($demo === 0 && ! $marker ? 'OK' : 'WARN', "{$demo} demo account(s) (@example.test); demo marker file present: ".($marker ? 'yes' : 'no'));
        $this->report(config('demo.user_password') === null || config('demo.user_password') === '' ? 'OK' : 'WARN', 'demo password configured: '.(config('demo.user_password') ? 'yes' : 'no'));
    }

    /**
     * @param  list<string>  $roles
     * @return Builder
     */
    private function usersWithRole(array $roles)
    {
        return DB::table('users')->where('is_active', true)->whereExists(fn ($q) => $q->select(DB::raw(1))->from('model_has_roles as m')
            ->join('roles as r', 'r.id', '=', 'm.role_id')->whereColumn('m.model_id', 'users.id')->where('m.model_type', 'App\\Models\\User')->whereIn('r.name', $roles));
    }

    private function roles(): void
    {
        if (Schema::hasTable('role_settings')) {
            $missing = DB::table('roles')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('role_settings as s')->whereColumn('s.role_id', 'roles.id'))->count();
            $this->report($missing === 0 ? 'OK' : 'FAIL', "{$missing} role(s) have no role_settings row");
            $custom = DB::table('role_settings')->where('is_system', false)->count();
            $this->report($custom === 0 ? 'OK' : 'WARN', "{$custom} role(s) outside the built-in ".count(RolesAndPermissionsSeeder::BUILT_IN_ROLES).' (expected?)');
        } else {
            $this->report('FAIL', 'role_settings table is missing');
        }

        $keys = collect(self::EXPECTED_ON)->flatten()->merge(collect(self::EXPECTED_OFF)->flatten())->unique()->values();
        $absent = $keys->reject(fn (string $k) => DB::table('permissions')->where('name', $k)->exists());
        $this->report($absent->isEmpty() ? 'OK' : 'FAIL', $absent->isEmpty() ? 'all '.$keys->count().' permission keys exist' : 'permission key(s) missing: '.$absent->implode(', ').' (run the RolesAndPermissionsSeeder, see the checklist)');

        $held = fn (string $role): array => DB::table('role_has_permissions as rp')->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('r.name', $role)->pluck('p.name')->all();
        foreach (self::EXPECTED_ON as $role => $perms) {
            if (! DB::table('roles')->where('name', $role)->exists()) {
                $this->report('FAIL', "role {$role} does not exist");

                continue;
            }
            foreach (array_diff($perms, $held($role)) as $p) {
                $this->report('WARN', "role {$role}: switch {$p} ON");
            }
        }
        foreach (self::EXPECTED_OFF as $role => $perms) {
            foreach (array_intersect($perms, $held($role)) as $p) {
                $this->report('WARN', "role {$role}: switch {$p} OFF");
            }
        }
    }

    private function content(): void
    {
        $expected = array_keys(ReportingSeeder::templates());
        $present = DB::table('report_templates')->where('is_active', true)->whereIn('key', $expected)->count();
        $this->report($present === count($expected) ? 'OK' : 'FAIL', "{$present} of ".count($expected).' report card layouts present');

        $profile = SchoolProfile::all();
        $this->report($profile['name'] !== '' && $profile['motto'] !== '' ? 'OK' : 'WARN', 'school name set: '.($profile['name'] !== '' ? 'yes' : 'no').', motto set: '.($profile['motto'] !== '' ? 'yes' : 'no'));
    }

    private function platform(): void
    {
        $missing = collect(['jobs', 'failed_jobs', 'cache', 'cache_locks', 'sessions'])->reject(fn (string $t) => Schema::hasTable($t));
        $this->report($missing->isEmpty() ? 'OK' : 'FAIL', $missing->isEmpty() ? 'queue, cache and session tables exist' : 'missing table(s): '.$missing->implode(', '));

        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $this->report($failed === 0 ? 'OK' : 'WARN', "{$failed} failed job(s)");

        // Read the configured path, not the disk object: building a local disk creates a missing folder.
        $root = (string) config('filesystems.disks.private.root');
        $this->report(is_dir($root) && is_writable($root) ? 'OK' : 'FAIL', 'private storage folder exists and is writable: '.(is_dir($root) && is_writable($root) ? 'yes' : 'no'));

        $driver = (string) config('mail.default');
        $discarded = in_array($driver, ['log', 'array'], true);
        $this->report($discarded && app()->environment('production') ? 'WARN' : 'OK', 'mail driver is a real mailer: '.($discarded ? 'no (mail is not delivered)' : 'yes'));
        $this->report('OK', 'report e-mail dispatch (4e) is not in this release: no guard to check');
        $invite = (bool) config('portal.invite_email');
        $this->report($invite ? 'WARN' : 'OK', 'PORTAL_INVITE_EMAIL is '.($invite ? 'true (invite e-mails will be sent)' : 'false (activation codes only)'));
    }

    /**
     * Term 1 report cards per level (primary, secondary): how many pupils have a card parents can open and how many do not.
     * v2 has no fee hold: a "held" card is simply one nobody has published. Counts only. Pupils with no card at all are not counted here.
     */
    private function heldCards(): void
    {
        if (! Schema::hasTable('report_cards')) {
            return;
        }
        $first = DB::table('terms as t')->join('academic_years as y', 'y.id', '=', 't.academic_year_id')->where('y.is_current', true)->min('t.sort_order');
        foreach (['primary', 'secondary'] as $level) {
            $levelTermId = DB::table('level_terms as lt')->join('terms as t', 't.id', '=', 'lt.term_id')->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
                ->where('y.is_current', true)->where('t.sort_order', $first)->where('lt.level', $level)->value('lt.id');
            if ($levelTermId === null) {
                continue;
            }
            $latest = DB::table('report_cards')->where('level_term_id', $levelTermId)->selectRaw('student_id, max(version) as v')->groupBy('student_id');
            $rows = DB::table('report_cards as c')->joinSub($latest, 'l', fn ($j) => $j->on('l.student_id', '=', 'c.student_id')->on('l.v', '=', 'c.version'))
                ->where('c.level_term_id', $levelTermId)->get(['c.status']);
            $open = $rows->whereIn('status', ReportCard::LIVE)->count();
            $this->report('OK', "{$level}: Term 1 report cards, {$open} visible to parents, ".($rows->count() - $open).' not published (these stay hidden until someone publishes them)');
        }
    }

    private function portalAndExams(): void
    {
        $this->report('OK', DB::table('guardians')->whereNotNull('user_id')->count().' guardian(s) have a portal login');
        if (Schema::hasTable('examination_windows')) {
            $open = DB::table('examination_windows')->where('status', 'open')->where('closes_at', '>', now())->count();
            $this->report($open === 0 ? 'OK' : 'WARN', "{$open} exam window(s) open (review and print are new: close them until you have tried them)");
        }
    }
}
