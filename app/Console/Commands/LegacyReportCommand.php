<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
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

        $this->teachingLines($year);

        return self::SUCCESS;
    }

    /** Counts only; class names and section codes are school structure, not personal data. */
    private function teachingLines(?AcademicYear $year): void
    {
        $perSection = DB::table('subjects')->join('sections', 'sections.id', '=', 'subjects.section_id')->groupBy('sections.code')->orderBy('sections.code')->pluck(DB::raw('COUNT(*)'), 'sections.code');
        $this->line('subjects per section: '.($perSection->map(fn ($n, $code) => "{$code} {$n}")->implode('  ') ?: 'none'));
        $this->line('optional subjects: '.DB::table('subjects')->where('is_optional', true)->count());
        $yearId = $year?->id;
        $assigned = DB::table('teacher_assignments')->where('academic_year_id', $yearId)->groupBy('class_id')->pluck(DB::raw('COUNT(*)'), 'class_id');
        $homeroom = DB::table('class_staff')->where('role', 'homeroom')->pluck('class_id')->flip();
        $optional = DB::table('student_subjects')->where('academic_year_id', $yearId)->groupBy('class_id')->pluck(DB::raw('COUNT(*)'), 'class_id');
        $noHomeroom = [];
        $noAssign = [];
        foreach (SchoolClass::with('yearGroup')->orderBy('id')->get() as $class) {
            $this->line("class {$class->display_name}: assignments ".($assigned[$class->id] ?? 0).', optional rows '.($optional[$class->id] ?? 0));
            if (! $homeroom->has($class->id)) {
                $noHomeroom[] = $class->display_name;
            }
            if (! isset($assigned[$class->id])) {
                $noAssign[] = $class->display_name;
            }
        }
        $this->line('classes without a homeroom ('.count($noHomeroom).'): '.implode(', ', $noHomeroom));
        $this->line('classes with no assignments ('.count($noAssign).'): '.implode(', ', $noAssign));
        $teaching = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['subject_teacher', 'homeroom_teacher', 'assistant_teacher'])->distinct()->pluck('model_has_roles.model_id')->map(fn ($i) => (int) $i);
        $busy = DB::table('teacher_assignments')->where('academic_year_id', $yearId)->pluck('user_id')->merge(DB::table('class_staff')->pluck('user_id'))->map(fn ($i) => (int) $i)->unique();
        $withSection = DB::table('user_sections')->pluck('user_id')->map(fn ($i) => (int) $i)->unique();
        $this->line('teachers without any assignment or class: '.$teaching->diff($busy)->count());
        $this->line('teachers with assignments but no section: '.$busy->diff($withSection)->count());
    }
}
