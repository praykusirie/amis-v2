<?php

use App\Modules\Core\Http\Controllers\AcademicYearController;
use App\Modules\Core\Http\Controllers\ClassController;
use App\Modules\Core\Http\Controllers\LevelTermController;
use App\Modules\Core\Http\Controllers\SectionController;
use App\Modules\Core\Http\Controllers\TermController;
use App\Modules\Core\Http\Controllers\YearGroupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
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
    Route::post('level-terms/{levelTerm}/release-results', [LevelTermController::class, 'releaseResults'])->name('level-terms.release-results');
    Route::post('level-terms/{levelTerm}/unrelease-results', [LevelTermController::class, 'unreleaseResults'])->name('level-terms.unrelease-results');
    Route::post('level-terms/{levelTerm}/open-edit-window', [LevelTermController::class, 'openEditWindow'])->name('level-terms.open-edit-window');
    Route::post('level-terms/{levelTerm}/close-edit-window', [LevelTermController::class, 'closeEditWindow'])->name('level-terms.close-edit-window');
});
