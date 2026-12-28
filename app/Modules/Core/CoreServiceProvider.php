<?php

namespace App\Modules\Core;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SavedView;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Policies\AcademicYearPolicy;
use App\Modules\Core\Policies\ClassPolicy;
use App\Modules\Core\Policies\ClassStaffPolicy;
use App\Modules\Core\Policies\LevelTermPolicy;
use App\Modules\Core\Policies\SavedViewPolicy;
use App\Modules\Core\Policies\SectionPolicy;
use App\Modules\Core\Policies\StudentLeaveRequestPolicy;
use App\Modules\Core\Policies\StudentPolicy;
use App\Modules\Core\Policies\StudentSubjectPolicy;
use App\Modules\Core\Policies\SubjectPolicy;
use App\Modules\Core\Policies\TeacherAssignmentPolicy;
use App\Modules\Core\Policies\TermPolicy;
use App\Modules\Core\Policies\YearGroupPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(Section::class, SectionPolicy::class);
        Gate::policy(YearGroup::class, YearGroupPolicy::class);
        Gate::policy(SchoolClass::class, ClassPolicy::class);
        Gate::policy(AcademicYear::class, AcademicYearPolicy::class);
        Gate::policy(Term::class, TermPolicy::class);
        Gate::policy(LevelTerm::class, LevelTermPolicy::class);
        Gate::policy(ClassStaff::class, ClassStaffPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(SavedView::class, SavedViewPolicy::class);
        Gate::policy(StudentLeaveRequest::class, StudentLeaveRequestPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(TeacherAssignment::class, TeacherAssignmentPolicy::class);
        Gate::policy(StudentSubject::class, StudentSubjectPolicy::class);
    }
}
