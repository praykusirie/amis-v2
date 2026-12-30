<?php

use App\Modules\Examinations\Http\Controllers\SubmissionController;
use App\Modules\Examinations\Http\Controllers\SubmissionFileController;
use App\Modules\Examinations\Http\Controllers\WindowController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('exams')->name('exams.')->group(function () {
    Route::get('/', [SubmissionController::class, 'index'])->name('index');
    Route::get('create', [SubmissionController::class, 'create'])->name('create');
    Route::post('/', [SubmissionController::class, 'store'])->middleware('throttle:30,1,exams')->name('store');

    Route::get('windows', [WindowController::class, 'index'])->name('windows.index');
    Route::get('windows/create', [WindowController::class, 'create'])->name('windows.create');
    Route::post('windows', [WindowController::class, 'store'])->middleware('throttle:30,1,exams')->name('windows.store');
    Route::get('windows/{window}/edit', [WindowController::class, 'edit'])->whereNumber('window')->name('windows.edit');
    Route::put('windows/{window}', [WindowController::class, 'update'])->whereNumber('window')->middleware('throttle:30,1,exams')->name('windows.update');
    Route::post('windows/{window}/close', [WindowController::class, 'close'])->whereNumber('window')->middleware('throttle:30,1,exams')->name('windows.close');

    Route::get('{paper}', [SubmissionController::class, 'show'])->whereUuid('paper')->name('show');
    Route::put('{paper}/copies', [SubmissionController::class, 'copies'])->whereUuid('paper')->middleware('throttle:30,1,exams')->name('copies');
    Route::get('{paper}/file', SubmissionFileController::class)->whereUuid('paper')->middleware('throttle:120,1,exams-file')->name('download');
});
