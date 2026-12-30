<?php

namespace App\Console\Commands;

use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\TeacherAssignment;
use Illuminate\Console\Command;

/**
 * Pre-go-live check: since 2026-12-29 a secondary homeroom teacher enters marks only for the subjects assigned to them, so a homeroom
 * teacher with no assignment this year can only view. Prints COUNTS only (no names, no ids) so it is safe to run on real data and paste back.
 */
class ReadinessHomeroomCommand extends Command
{
    protected $signature = 'readiness:homeroom-without-assignments';

    protected $description = 'Count secondary homeroom teachers with no subject assignment this year (counts only, no names)';

    public function handle(): int
    {
        $year = AcademicYear::where('is_current', true)->first();
        if ($year === null) {
            $this->error('No current academic year is set.');

            return self::FAILURE;
        }

        $assignedUsers = TeacherAssignment::where('academic_year_id', $year->id)->distinct()->pluck('user_id')->flip();
        $homerooms = ClassStaff::where('role', 'homeroom')
            ->with('schoolClass.yearGroup.section')->get()
            ->filter(fn (ClassStaff $s) => $s->schoolClass !== null && $s->schoolClass->is_active
                && EntryKinds::level($s->schoolClass->yearGroup->section->code) === 'secondary'
                && in_array('numeric', EntryKinds::for($s->schoolClass->yearGroup->section->code), true));

        $teachers = $homerooms->pluck('user_id')->unique();
        $without = $teachers->reject(fn (int $id) => $assignedUsers->has($id));
        $classesWithout = $homerooms->filter(fn (ClassStaff $s) => ! $assignedUsers->has($s->user_id))->pluck('class_id')->unique();
        $classesNoSubject = $homerooms->pluck('class_id')->unique()
            ->reject(fn (int $classId) => TeacherAssignment::where('academic_year_id', $year->id)->where('class_id', $classId)->exists());

        $this->line("Academic year: {$year->year_label}");
        $this->line('Secondary homeroom teachers: '.$teachers->count());
        $this->line('  with at least one subject assignment this year: '.($teachers->count() - $without->count()));
        $this->line('  with NO subject assignment (can only view marks): '.$without->count());
        $this->line('Secondary classes whose homeroom teacher has no assignment: '.$classesWithout->count());
        $this->line('Secondary classes with a homeroom but no subject assignment at all: '.$classesNoSubject->count());
        $this->line('Secondary classes in total: '.SchoolClass::with('yearGroup.section')->where('is_active', true)->get()->filter(fn (SchoolClass $c) => EntryKinds::level($c->yearGroup->section->code) === 'secondary')->count());

        return self::SUCCESS;
    }
}
