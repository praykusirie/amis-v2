<?php

use App\Modules\Portal\Http\Controllers\PortalChildController;
use App\Modules\Portal\Http\Controllers\PortalHomeController;
use App\Modules\Portal\Http\Controllers\PortalPhotoController;
use App\Modules\Portal\Http\Controllers\PortalResultsController;
use App\Modules\Portal\Http\Middleware\PortalResponse;
use Illuminate\Support\Facades\Route;

// The parent portal. Every page is for the signed-in guardian's own children (OwnChildren); any miss is a 404.
Route::middleware(['web', 'auth', PortalResponse::class])->prefix('portal')->name('portal.')->group(function () {
    Route::get('/', PortalHomeController::class)->name('home');
    Route::get('children/{id}', [PortalChildController::class, 'show'])->name('child');
    Route::get('children/{id}/report-cards', [PortalChildController::class, 'reports'])->name('child.reports');
    Route::get('children/{id}/results', PortalResultsController::class)->name('child.results');
    Route::get('children/{id}/photo', PortalPhotoController::class)->name('child.photo');
});
