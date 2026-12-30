<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SessionsController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Modules\Identity\Http\Controllers\StaffPhotoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    // profile.destroy removed: no self-delete (R6, task 1.3).

    // Self-service photo: PHP does not parse multipart on PATCH so these use POST/DELETE.
    Route::post('settings/profile/photo', function (Request $request) {
        return app(StaffPhotoController::class)->update($request, $request->user());
    })->name('profile.photo.update');
    Route::delete('settings/profile/photo', function (Request $request) {
        return app(StaffPhotoController::class)->destroy($request, $request->user());
    })->name('profile.photo.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->name('appearance');

    Route::get('settings/sessions', [SessionsController::class, 'index'])->name('settings.sessions.index');

    Route::middleware('password.confirm')->group(function () {
        Route::delete('settings/sessions', [SessionsController::class, 'destroyOthers'])->middleware('throttle:6,1')->name('settings.sessions.destroy-others');
        Route::get('settings/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.index');
        Route::post('settings/two-factor', [TwoFactorController::class, 'store'])->name('two-factor.enable');
        Route::post('settings/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:6,1')->name('two-factor.confirm');
        Route::get('settings/two-factor/qr-code', [TwoFactorController::class, 'qrCode'])->name('two-factor.qr-code');
        Route::get('settings/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::post('settings/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes.regenerate');
        Route::delete('settings/two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.disable');
    });
});
