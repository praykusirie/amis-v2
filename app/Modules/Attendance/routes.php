<?php

use App\Modules\Attendance\Http\Controllers\ClosureController;
use App\Modules\Attendance\Http\Controllers\RegisterController;
use App\Modules\Attendance\Http\Controllers\TrashController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('attendance')->name('attendance.')->group(function () {
    Route::get('register', [RegisterController::class, 'index'])->name('register.index');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:120,1')->name('register.store');
    Route::post('register/clear', [RegisterController::class, 'clear'])->middleware('throttle:30,1')->name('register.clear');

    Route::post('trash/{trash}/restore', [TrashController::class, 'restore'])->middleware('throttle:30,1')->name('trash.restore');

    Route::get('closures', [ClosureController::class, 'index'])->name('closures.index');
    Route::post('closures', [ClosureController::class, 'store'])->middleware('throttle:30,1')->name('closures.store');
    Route::delete('closures/{closure}', [ClosureController::class, 'destroy'])->middleware('throttle:30,1')->name('closures.destroy');
});
