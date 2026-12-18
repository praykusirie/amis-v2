<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyReportCommand extends Command
{
    protected $signature = 'legacy:report {--confirm-target= : the exact target database name}';

    protected $description = 'Read-only reconciliation: counts of what the legacy imports put in the target';

    public function handle(): int
    {
        $db = TargetGuard::connectedDatabase();
        $this->line("TARGET {$db}   MODE read-only");
        try {
            TargetGuard::check($this->option('confirm-target'), $db);
        } catch (LegacyRefused $e) {
            $this->error("REFUSED {$e->reason}");

            return self::FAILURE;
        }
        foreach (DB::table('legacy_id_map')->selectRaw('source, entity, COUNT(*) as n')->groupBy('source', 'entity')->orderBy('source')->orderBy('entity')->get() as $row) {
            $this->line("map {$row->source}/{$row->entity}: {$row->n}");
        }
        $year = AcademicYear::where('is_current', true)->first();
        $this->line('students: '.DB::table('students')->count());
        $this->line('enrolled in current year: '.($year ? DB::table('student_enrollments')->where('academic_year_id', $year->id)->where('status', 'active')->count() : 0));
        $this->line('students without a current enrolment: '.($year ? DB::table('students')->where('status', 'active')->whereNotExists(fn ($q) => $q->select('student_enrollments.id')->from('student_enrollments')->whereColumn('student_enrollments.student_id', 'students.id')->where('academic_year_id', $year->id)->where('status', 'active'))->count() : 0));
        $this->line('guardians: '.DB::table('guardians')->count());
        $this->line('guardian links: '.DB::table('guardian_student')->count());
        $this->line('users: '.DB::table('users')->count());
        $this->line('map rows pointing at a missing student: '.DB::table('legacy_id_map')->where('entity', 'student')->whereNotExists(fn ($q) => $q->select('students.id')->from('students')->whereColumn('students.id', 'legacy_id_map.new_id'))->count());

        return self::SUCCESS;
    }
}
