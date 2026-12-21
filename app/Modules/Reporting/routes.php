<?php

use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Reporting\Http\Controllers\ReportExportController;
use App\Modules\Reporting\Support\ReportGroup;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('reports')->group(function () {
    // "My exports" first: its segment must not be read as a group name.
    Route::get('exports', [ReportExportController::class, 'index'])->name('reports.exports.index');
    Route::get('exports/{export}/download', [ReportExportController::class, 'download'])->middleware('signed')->name('reports.exports.download');
    Route::delete('exports/{export}', [ReportExportController::class, 'destroy'])->name('reports.exports.destroy');

    $groups = array_map(fn (ReportGroup $g) => $g->value, ReportGroup::cases());
    foreach ($groups as $group) {
        Route::get($group, [ReportController::class, 'group'])->defaults('group', $group)->name("reports.{$group}");
    }
    Route::get('{group}/{report}', [ReportController::class, 'show'])->whereIn('group', $groups)->name('reports.show');
    Route::post('{group}/{report}/exports', [ReportExportController::class, 'store'])->whereIn('group', $groups)->middleware('throttle:10,1')->name('reports.exports.store');
});
