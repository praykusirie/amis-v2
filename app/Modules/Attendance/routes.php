<?php

use App\Modules\Attendance\Http\Controllers\ClosureController;
use App\Modules\Attendance\Http\Controllers\DashboardController;
use App\Modules\Attendance\Http\Controllers\RegisterController;
use App\Modules\Attendance\Http\Controllers\StudentHistoryController;
use App\Modules\Attendance\Http\Controllers\TermTotalsController;
use App\Modules\Attendance\Http\Controllers\TrashController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('attendance')->name('attendance.')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::get('students/{student}/history', [StudentHistoryController::class, 'show'])->middleware('throttle:60,1')->name('students.history');

    Route::get('register', [RegisterController::class, 'index'])->name('register.index');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:120,1')->name('register.store');
    Route::post('register/clear', [RegisterController::class, 'clear'])->middleware('throttle:30,1')->name('register.clear');

    Route::post('trash/{trash}/restore', [TrashController::class, 'restore'])->middleware('throttle:30,1')->name('trash.restore');

    Route::get('term-totals', [TermTotalsController::class, 'index'])->name('term-totals.index');
    Route::post('term-totals/sync', [TermTotalsController::class, 'sync'])->middleware('throttle:30,1')->name('term-totals.sync');
    Route::post('term-totals/sync-section', [TermTotalsController::class, 'syncSection'])->middleware('throttle:10,1')->name('term-totals.sync-section');
    Route::put('term-totals', [TermTotalsController::class, 'update'])->middleware('throttle:60,1')->name('term-totals.update');

    Route::get('closures', [ClosureController::class, 'index'])->name('closures.index');
    Route::post('closures', [ClosureController::class, 'store'])->middleware('throttle:30,1')->name('closures.store');
    Route::delete('closures/{closure}', [ClosureController::class, 'destroy'])->middleware('throttle:30,1')->name('closures.destroy');
});
