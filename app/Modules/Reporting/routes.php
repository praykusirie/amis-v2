<?php

use App\Modules\Reporting\Http\Controllers\ParentReportCardController;
use App\Modules\Reporting\Http\Controllers\ReportBrandingController;
use App\Modules\Reporting\Http\Controllers\ReportCardApprovalController;
use App\Modules\Reporting\Http\Controllers\ReportCardBatchController;
use App\Modules\Reporting\Http\Controllers\ReportCardController;
use App\Modules\Reporting\Http\Controllers\ReportCardTermController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Reporting\Http\Controllers\ReportExportController;
use App\Modules\Reporting\Support\ReportGroup;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('reports')->group(function () {
    // "My exports" first: its segment must not be read as a group name.
    Route::get('exports', [ReportExportController::class, 'index'])->name('reports.exports.index');
    Route::get('exports/{export}/download', [ReportExportController::class, 'download'])->middleware('signed')->name('reports.exports.download');
    Route::delete('exports/{export}', [ReportExportController::class, 'destroy'])->name('reports.exports.destroy');

    // Branding sits before the group routes: its segment must not be read as a group name.
    Route::get('branding', [ReportBrandingController::class, 'index'])->name('reports.branding.index');
    Route::put('branding/settings', [ReportBrandingController::class, 'saveSettings'])->name('reports.branding.settings');
    Route::post('branding/assets', [ReportBrandingController::class, 'storeAsset'])->middleware('throttle:20,1')->name('reports.branding.assets.store');
    Route::get('branding/assets/{asset}', [ReportBrandingController::class, 'showAsset'])->name('reports.branding.assets.show');
    Route::delete('branding/assets/{asset}', [ReportBrandingController::class, 'destroyAsset'])->name('reports.branding.assets.destroy');

    Route::get('cards', [ReportCardController::class, 'index'])->name('reports.cards.index');
    Route::post('cards', [ReportCardController::class, 'store'])->middleware('throttle:20,1')->name('reports.cards.store');
    Route::put('cards/terms', [ReportCardTermController::class, 'update'])->middleware('throttle:10,1')->name('reports.cards.terms.update');
    Route::post('cards/batches', [ReportCardBatchController::class, 'store'])->middleware('throttle:6,1')->name('reports.cards.batches.store');
    Route::post('cards/batches/{batch}/retry', [ReportCardBatchController::class, 'retry'])->middleware('throttle:6,1')->name('reports.cards.batches.retry');
    Route::get('cards/batches/{batch}/zip', [ReportCardBatchController::class, 'zip'])->middleware('throttle:20,1')->name('reports.cards.batches.zip');
    Route::post('cards/approve', [ReportCardApprovalController::class, 'approve'])->middleware('throttle:12,1')->name('reports.cards.approve');
    Route::post('cards/publish', [ReportCardApprovalController::class, 'publish'])->middleware('throttle:12,1')->name('reports.cards.publish');
    Route::post('cards/unpublish', [ReportCardApprovalController::class, 'unpublish'])->middleware('throttle:12,1')->name('reports.cards.unpublish');
    Route::post('cards/withdraw', [ReportCardApprovalController::class, 'withdraw'])->middleware('throttle:12,1')->name('reports.cards.withdraw');
    Route::get('cards/{card}/pdf', [ReportCardController::class, 'pdf'])->name('reports.cards.pdf');

    $groups = array_map(fn (ReportGroup $g) => $g->value, ReportGroup::cases());
    foreach ($groups as $group) {
        Route::get($group, [ReportController::class, 'group'])->defaults('group', $group)->name("reports.{$group}");
    }
    Route::get('{group}/{report}', [ReportController::class, 'show'])->whereIn('group', $groups)->name('reports.show');
    Route::post('{group}/{report}/exports', [ReportExportController::class, 'store'])->whereIn('group', $groups)->middleware('throttle:10,1')->name('reports.exports.store');
});

Route::middleware(['web', 'auth'])->get('parent/report-cards', [ParentReportCardController::class, 'index'])->name('parent.report-cards.index');
// A guardian's published cards (4d). The controller reads only through ParentReportCards, so every other family's, unpublished or stale-unapproved card is a 404.
Route::middleware(['web', 'auth'])->get('parent/report-cards/{uuid}/pdf', [ParentReportCardController::class, 'pdf'])->middleware('throttle:20,1')->whereUuid('uuid')->name('parent.report-cards.pdf');
