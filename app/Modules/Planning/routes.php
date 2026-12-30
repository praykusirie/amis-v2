<?php

use App\Modules\Planning\Http\Controllers\LessonPlanController;
use App\Modules\Planning\Http\Controllers\PlanningController;
use App\Modules\Planning\Http\Controllers\PlanningOverviewController;
use App\Modules\Planning\Http\Controllers\SchemeController;
use App\Modules\Planning\Http\Controllers\SchemeImportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('planning')->name('planning.')->group(function () {
    Route::get('/', [PlanningController::class, 'index'])->name('index');
    Route::get('overview', [PlanningOverviewController::class, 'index'])->name('overview');
    Route::get('schemes/{class}/{subject}', [SchemeController::class, 'show'])->whereNumber(['class', 'subject'])->name('schemes.show');
    Route::post('schemes/{class}/{subject}/setup', [SchemeController::class, 'setup'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.setup');
    Route::post('schemes/{class}/{subject}/submit', [SchemeController::class, 'submit'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.submit');
    Route::post('schemes/{class}/{subject}/approve', [SchemeController::class, 'approve'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.approve');
    Route::post('schemes/{class}/{subject}/reject', [SchemeController::class, 'reject'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.reject');
    Route::post('schemes/{class}/{subject}/copy', [SchemeController::class, 'copy'])->whereNumber(['class', 'subject'])->middleware('throttle:30,1')->name('schemes.copy');
    // Upload an existing scheme (.xlsx or .csv): upload, map, preview, import. Only the uploader's own import; any other id is a 404.
    Route::get('import/template', [SchemeImportController::class, 'template'])->name('import.template');
    Route::get('import', [SchemeImportController::class, 'create'])->name('import.create');
    Route::post('import', [SchemeImportController::class, 'store'])->middleware('throttle:20,1')->name('import.store');
    Route::get('import/{schemeImport}', [SchemeImportController::class, 'show'])->whereNumber('schemeImport')->name('import.show');
    Route::post('import/{schemeImport}/map', [SchemeImportController::class, 'map'])->whereNumber('schemeImport')->middleware('throttle:30,1')->name('import.map');
    Route::post('import/{schemeImport}/commit', [SchemeImportController::class, 'commit'])->whereNumber('schemeImport')->middleware('throttle:20,1')->name('import.commit');
    Route::delete('import/{schemeImport}', [SchemeImportController::class, 'cancel'])->whereNumber('schemeImport')->name('import.cancel');
    Route::put('rows/{row}', [SchemeController::class, 'update'])->whereNumber('row')->middleware('throttle:120,1')->name('rows.update');
    Route::post('rows/{row}/reopen', [SchemeController::class, 'reopen'])->whereNumber('row')->middleware('throttle:30,1')->name('rows.reopen');
    // Optional lesson plans: draft and submitted only. A plan the user may not see is a 404.
    Route::get('rows/{row}/lessons', [LessonPlanController::class, 'index'])->whereNumber('row')->name('lessons.index');
    Route::post('rows/{row}/lessons', [LessonPlanController::class, 'store'])->whereNumber('row')->middleware('throttle:30,1')->name('lessons.store');
    Route::get('lessons/{plan}', [LessonPlanController::class, 'show'])->whereNumber('plan')->name('lessons.show');
    Route::put('lessons/{plan}', [LessonPlanController::class, 'update'])->whereNumber('plan')->middleware('throttle:120,1')->name('lessons.update');
    Route::post('lessons/{plan}/submit', [LessonPlanController::class, 'submit'])->whereNumber('plan')->middleware('throttle:30,1')->name('lessons.submit');
    Route::post('lessons/{plan}/reopen', [LessonPlanController::class, 'reopen'])->whereNumber('plan')->middleware('throttle:30,1')->name('lessons.reopen');
});
