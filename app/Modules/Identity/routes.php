<?php

use App\Modules\Identity\Http\Controllers\GuardianController;
use App\Modules\Identity\Http\Controllers\GuardianStudentController;
use App\Modules\Identity\Http\Controllers\StaffController;
use App\Modules\Identity\Http\Controllers\StaffPhotoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    // Staff management
    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');
    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::get('staff/{staff}', [StaffController::class, 'show'])->name('staff.show');
    Route::get('staff/{staff}/edit', [StaffController::class, 'edit'])->name('staff.edit');
    Route::patch('staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
    Route::patch('staff/{staff}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
    Route::patch('staff/{staff}/reactivate', [StaffController::class, 'reactivate'])->name('staff.reactivate');
    Route::post('staff/{staff}/resend-set-password', [StaffController::class, 'resendSetPassword'])->name('staff.resend-set-password');

    // Staff photo (served from private storage)
    Route::get('staff/{staff}/photo', [StaffPhotoController::class, 'show'])->name('staff.photo');
    Route::post('staff/{staff}/photo', [StaffPhotoController::class, 'update'])->name('staff.photo.update');
    Route::delete('staff/{staff}/photo', [StaffPhotoController::class, 'destroy'])->name('staff.photo.destroy');

    // Guardians
    Route::post('guardians', [GuardianController::class, 'store'])->name('guardians.store');
    Route::get('guardians/{guardian}/edit', [GuardianController::class, 'edit'])->name('guardians.edit');
    Route::patch('guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');

    // Per-student guardian management
    Route::get('students/{student}/guardians/search', [GuardianStudentController::class, 'search'])->name('students.guardians.search');
    Route::post('students/{student}/guardians', [GuardianStudentController::class, 'link'])->name('students.guardians.link');
    Route::delete('students/{student}/guardians/{guardian}', [GuardianStudentController::class, 'unlink'])->name('students.guardians.unlink');
});
