<?php

use App\Modules\Core\Http\Controllers\AcademicYearController;
use App\Modules\Core\Http\Controllers\LevelTermController;
use App\Modules\Core\Http\Controllers\SectionController;
use App\Modules\Core\Http\Controllers\TermController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::get('sections', [SectionController::class, 'index'])->name('sections.index');
    Route::post('sections', [SectionController::class, 'store'])->name('sections.store');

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
