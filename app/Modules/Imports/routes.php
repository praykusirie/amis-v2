<?php

use App\Modules\Imports\Http\Controllers\ImportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    // Students
    Route::get('imports/students/create', [ImportController::class, 'create'])->name('imports.students.create');
    Route::post('imports/students', [ImportController::class, 'store'])->name('imports.students.store');
    Route::get('imports/template/students', [ImportController::class, 'template'])->name('imports.template.students');

    // Staff
    Route::get('imports/staff/create', [ImportController::class, 'staffCreate'])->name('imports.staff.create');
    Route::post('imports/staff', [ImportController::class, 'staffStore'])->name('imports.staff.store');

    // Teaching load
    Route::get('imports/teaching-load/create', [ImportController::class, 'teachingLoadCreate'])->name('imports.teaching-load.create');
    Route::post('imports/teaching-load', [ImportController::class, 'teachingLoadStore'])->name('imports.teaching-load.store');

    // Shared (type-aware)
    Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::get('imports/{import}/status', [ImportController::class, 'status'])->name('imports.status');
    Route::post('imports/{import}/commit', [ImportController::class, 'commit'])->name('imports.commit');
    Route::get('imports/{import}/result', [ImportController::class, 'result'])->name('imports.result');
    Route::post('imports/{import}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');
    Route::get('imports/{import}/export-errors', [ImportController::class, 'exportErrors'])->name('imports.export-errors');
});
