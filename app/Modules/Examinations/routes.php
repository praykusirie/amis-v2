<?php

use App\Modules\Examinations\Http\Controllers\ExcuseController;
use App\Modules\Examinations\Http\Controllers\PrintController;
use App\Modules\Examinations\Http\Controllers\ReviewController;
use App\Modules\Examinations\Http\Controllers\SubmissionController;
use App\Modules\Examinations\Http\Controllers\SubmissionFileController;
use App\Modules\Examinations\Http\Controllers\WindowController;
use App\Modules\Examinations\Http\Controllers\WorksheetController;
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

    Route::get('worksheets', [WorksheetController::class, 'index'])->name('worksheets.index');
    Route::get('worksheets/create', [WorksheetController::class, 'create'])->name('worksheets.create');
    Route::post('worksheets', [WorksheetController::class, 'store'])->middleware('throttle:30,1,exams')->name('worksheets.store');

    Route::get('print', [PrintController::class, 'index'])->name('print');
    Route::post('print', [PrintController::class, 'mark'])->middleware('throttle:60,1,exams-print')->name('print.mark');
    Route::post('{paper}/reprint', [PrintController::class, 'reprint'])->whereUuid('paper')->middleware('throttle:60,1,exams-print')->name('print.reprint');
    Route::put('{paper}/print-copies', [PrintController::class, 'copies'])->whereUuid('paper')->middleware('throttle:60,1,exams-print')->name('print.copies');

    Route::get('review', [ReviewController::class, 'index'])->name('review');
    Route::get('excuses', [ExcuseController::class, 'index'])->name('excuses.index');
    Route::post('excuses', [ExcuseController::class, 'store'])->middleware('throttle:30,1,exams')->name('excuses.store');
    Route::post('excuses/{excuse}/decide', [ExcuseController::class, 'decide'])->whereNumber('excuse')->middleware('throttle:60,1,exams-review')->name('excuses.decide');

    Route::post('{paper}/review', [ReviewController::class, 'decide'])->whereUuid('paper')->middleware('throttle:60,1,exams-review')->name('review.decide');
    Route::get('{paper}/resubmit', [SubmissionController::class, 'resubmit'])->whereUuid('paper')->name('resubmit');
    Route::post('{paper}/resubmit', [SubmissionController::class, 'resubmitStore'])->whereUuid('paper')->middleware('throttle:30,1,exams')->name('resubmit.store');

    Route::get('{paper}', [SubmissionController::class, 'show'])->whereUuid('paper')->name('show');
    Route::put('{paper}/copies', [SubmissionController::class, 'copies'])->whereUuid('paper')->middleware('throttle:30,1,exams')->name('copies');
    Route::get('{paper}/file', SubmissionFileController::class)->whereUuid('paper')->middleware('throttle:120,1,exams-file')->name('download');
});
