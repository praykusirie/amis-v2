<?php

use App\Modules\Planning\Http\Controllers\PlanningController;
use App\Modules\Planning\Http\Controllers\SchemeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('planning')->name('planning.')->group(function () {
    Route::get('/', [PlanningController::class, 'index'])->name('index');
    Route::get('schemes/{class}/{subject}', [SchemeController::class, 'show'])->whereNumber(['class', 'subject'])->name('schemes.show');
    Route::post('schemes/{class}/{subject}/setup', [SchemeController::class, 'setup'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.setup');
    Route::post('schemes/{class}/{subject}/submit', [SchemeController::class, 'submit'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.submit');
    Route::post('schemes/{class}/{subject}/approve', [SchemeController::class, 'approve'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.approve');
    Route::post('schemes/{class}/{subject}/reject', [SchemeController::class, 'reject'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.reject');
    Route::post('schemes/{class}/{subject}/copy', [SchemeController::class, 'copy'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.copy');
    Route::put('rows/{row}', [SchemeController::class, 'update'])->whereNumber('row')->middleware('throttle:120,1')->name('rows.update');
    Route::post('rows/{row}/reopen', [SchemeController::class, 'reopen'])->whereNumber('row')->middleware('throttle:30,1')->name('rows.reopen');
});
