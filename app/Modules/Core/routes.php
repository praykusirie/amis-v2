<?php

use App\Modules\Core\Http\Controllers\AcademicYearController;
use App\Modules\Core\Http\Controllers\ClassController;
use App\Modules\Core\Http\Controllers\ClassStaffController;
use App\Modules\Core\Http\Controllers\GlobalSearchController;
use App\Modules\Core\Http\Controllers\LevelTermController;
use App\Modules\Core\Http\Controllers\SavedViewController;
use App\Modules\Core\Http\Controllers\SchoolProfileController;
use App\Modules\Core\Http\Controllers\SchoolSetupController;
use App\Modules\Core\Http\Controllers\SectionController;
use App\Modules\Core\Http\Controllers\StudentController;
use App\Modules\Core\Http\Controllers\StudentLeaveRequestController;
use App\Modules\Core\Http\Controllers\StudentPhotoController;
use App\Modules\Core\Http\Controllers\StudentSubjectController;
use App\Modules\Core\Http\Controllers\SubjectController;
use App\Modules\Core\Http\Controllers\TeacherAssignmentController;
use App\Modules\Core\Http\Controllers\TermController;
use App\Modules\Core\Http\Controllers\YearGroupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('search', [GlobalSearchController::class, 'index'])->middleware('throttle:60,1')->name('search.index');
    Route::post('saved-views', [SavedViewController::class, 'store'])->middleware('throttle:30,1')->name('saved-views.store');
    Route::delete('saved-views/{savedView}', [SavedViewController::class, 'destroy'])->name('saved-views.destroy');
    Route::get('school-setup', [SchoolSetupController::class, 'index'])->name('school-setup.index');
    Route::get('school-setup/profile', [SchoolProfileController::class, 'show'])->name('school-setup.profile');
    Route::put('school-setup/profile', [SchoolProfileController::class, 'update'])->middleware('throttle:20,1')->name('school-setup.profile.update');

    Route::get('sections', [SectionController::class, 'index'])->name('sections.index');
    Route::post('sections', [SectionController::class, 'store'])->name('sections.store');
    Route::get('sections/{section}/edit', [SectionController::class, 'edit'])->name('sections.edit');
    Route::patch('sections/{section}', [SectionController::class, 'update'])->name('sections.update');
    Route::delete('sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');

    Route::get('year-groups', [YearGroupController::class, 'index'])->name('year-groups.index');
    Route::get('year-groups/create', [YearGroupController::class, 'create'])->name('year-groups.create');
    Route::post('year-groups', [YearGroupController::class, 'store'])->name('year-groups.store');
    Route::get('year-groups/{yearGroup}/edit', [YearGroupController::class, 'edit'])->name('year-groups.edit');
    Route::patch('year-groups/{yearGroup}', [YearGroupController::class, 'update'])->name('year-groups.update');
    Route::delete('year-groups/{yearGroup}', [YearGroupController::class, 'destroy'])->name('year-groups.destroy');

    Route::get('classes', [ClassController::class, 'index'])->name('classes.index');
    Route::get('classes/create', [ClassController::class, 'create'])->name('classes.create');
    Route::post('classes', [ClassController::class, 'store'])->name('classes.store');
    Route::get('classes/{schoolClass}', [ClassController::class, 'show'])->whereNumber('schoolClass')->name('classes.show');
    Route::get('classes/{schoolClass}/edit', [ClassController::class, 'edit'])->name('classes.edit');
    Route::patch('classes/{schoolClass}', [ClassController::class, 'update'])->name('classes.update');
    Route::delete('classes/{schoolClass}', [ClassController::class, 'destroy'])->name('classes.destroy');

    Route::get('academic-years', [AcademicYearController::class, 'index'])->name('academic-years.index');
    Route::post('academic-years', [AcademicYearController::class, 'store'])->name('academic-years.store');
    Route::get('academic-years/{academicYear}', [AcademicYearController::class, 'show'])->name('academic-years.show');
    Route::patch('academic-years/{academicYear}', [AcademicYearController::class, 'update'])->name('academic-years.update');
    Route::post('academic-years/{academicYear}/set-current', [AcademicYearController::class, 'setCurrent'])->name('academic-years.set-current');

    Route::post('academic-years/{academicYear}/terms', [TermController::class, 'store'])->name('terms.store');
    Route::patch('academic-years/{academicYear}/terms/{term}', [TermController::class, 'update'])->name('terms.update');

    Route::post('level-terms/{levelTerm}/open', [LevelTermController::class, 'open'])->name('level-terms.open');
    Route::post('level-terms/{levelTerm}/close', [LevelTermController::class, 'close'])->name('level-terms.close');
    Route::post('level-terms/{levelTerm}/switch-current', [LevelTermController::class, 'switchCurrent'])->name('level-terms.switch-current');
    Route::post('level-terms/{levelTerm}/open-edit-window', [LevelTermController::class, 'openEditWindow'])->name('level-terms.open-edit-window');
    Route::post('level-terms/{levelTerm}/close-edit-window', [LevelTermController::class, 'closeEditWindow'])->name('level-terms.close-edit-window');
    Route::post('level-terms/{levelTerm}/assessment-period', [LevelTermController::class, 'setAssessmentPeriod'])->name('level-terms.assessment-period');

    // Students — static routes first to avoid {student} matching literal segments
    Route::get('students', [StudentController::class, 'index'])->name('students.index');
    Route::get('students/create', [StudentController::class, 'create'])->name('students.create');
    Route::post('students', [StudentController::class, 'store'])->name('students.store');
    Route::get('students/leave-requests', [StudentLeaveRequestController::class, 'index'])->name('students.leave-requests.index');

    Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
    Route::patch('students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::post('students/{student}/move', [StudentController::class, 'move'])->name('students.move');
    Route::post('students/{student}/leave-requests', [StudentLeaveRequestController::class, 'store'])->name('students.leave-requests.store');

    // Student photos (served from private storage)
    Route::get('students/{student}/photo', [StudentPhotoController::class, 'show'])->name('students.photo');
    Route::post('students/{student}/photo', [StudentPhotoController::class, 'update'])->name('students.photo.update');
    Route::delete('students/{student}/photo', [StudentPhotoController::class, 'destroy'])->name('students.photo.destroy');

    // Withdrawal request review
    Route::post('leave-requests/{leaveRequest}/approve', [StudentLeaveRequestController::class, 'approve'])->name('leave-requests.approve');
    Route::post('leave-requests/{leaveRequest}/reject', [StudentLeaveRequestController::class, 'reject'])->name('leave-requests.reject');

    // Subjects
    Route::get('subjects', [SubjectController::class, 'index'])->name('subjects.index');
    Route::get('subjects/create', [SubjectController::class, 'create'])->name('subjects.create');
    Route::post('subjects', [SubjectController::class, 'store'])->name('subjects.store');
    Route::get('subjects/{subject}/edit', [SubjectController::class, 'edit'])->name('subjects.edit');
    Route::patch('subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
    Route::post('subjects/{subject}/deactivate', [SubjectController::class, 'deactivate'])->name('subjects.deactivate');

    // Class staff: overview (sidebar entry) + per-class management
    Route::get('class-staff', [ClassStaffController::class, 'overview'])->name('class-staff.index');
    Route::get('classes/{schoolClass}/staff', [ClassStaffController::class, 'index'])->name('class-staff.show');
    Route::post('classes/{schoolClass}/staff', [ClassStaffController::class, 'store'])->name('class-staff.store');
    Route::delete('classes/{schoolClass}/staff/{classStaff}', [ClassStaffController::class, 'destroy'])->name('class-staff.destroy');

    // Teacher assignments: overview + per-class management
    Route::get('teacher-assignments', [TeacherAssignmentController::class, 'overview'])->name('teacher-assignments.index');
    Route::post('teacher-assignments/bulk', [TeacherAssignmentController::class, 'storeBulk'])->name('teacher-assignments.bulk');
    Route::get('classes/{schoolClass}/teacher-assignments', [TeacherAssignmentController::class, 'index'])->name('teacher-assignments.show');
    Route::post('classes/{schoolClass}/teacher-assignments', [TeacherAssignmentController::class, 'store'])->name('teacher-assignments.store');
    Route::delete('classes/{schoolClass}/teacher-assignments/{teacherAssignment}', [TeacherAssignmentController::class, 'destroy'])->name('teacher-assignments.destroy');

    // Student optional-subject enrolment: overview + per-class management
    Route::get('student-subjects', [StudentSubjectController::class, 'overview'])->name('student-subjects.index');
    Route::get('classes/{schoolClass}/student-subjects', [StudentSubjectController::class, 'index'])->name('student-subjects.show');
    Route::post('classes/{schoolClass}/student-subjects', [StudentSubjectController::class, 'store'])->name('student-subjects.store');
    Route::delete('classes/{schoolClass}/student-subjects/{studentSubject}', [StudentSubjectController::class, 'destroy'])->name('student-subjects.destroy');
});
