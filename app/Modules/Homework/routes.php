<?php

use App\Modules\Homework\Http\Controllers\HomeworkAttachmentController;
use App\Modules\Homework\Http\Controllers\HomeworkController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('homework')->name('homework.')->group(function () {
    Route::get('/', [HomeworkController::class, 'index'])->name('index');
    Route::get('create', [HomeworkController::class, 'create'])->name('create');
    Route::post('/', [HomeworkController::class, 'store'])->middleware('throttle:30,1')->name('store');
    Route::get('{post}', [HomeworkController::class, 'show'])->whereUuid('post')->name('show');
    Route::get('{post}/edit', [HomeworkController::class, 'edit'])->whereUuid('post')->name('edit');
    // Multipart: the browser posts with _method=PUT, because PHP does not fill $_FILES on a real PUT request.
    Route::put('{post}', [HomeworkController::class, 'update'])->whereUuid('post')->middleware('throttle:30,1')->name('update');
    Route::post('{post}/withdraw', [HomeworkController::class, 'withdraw'])->whereUuid('post')->middleware('throttle:30,1')->name('withdraw');
    Route::get('{post}/files/{attachment}', [HomeworkAttachmentController::class, 'download'])->whereUuid(['post', 'attachment'])->middleware('throttle:120,1')->name('attachments.download');
});
