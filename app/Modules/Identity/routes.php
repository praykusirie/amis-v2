<?php

use App\Modules\Identity\Http\Controllers\GuardianController;
use App\Modules\Identity\Http\Controllers\GuardianStudentController;
use App\Modules\Identity\Http\Controllers\RolePermissionController;
use App\Modules\Identity\Http\Controllers\StaffController;
use App\Modules\Identity\Http\Controllers\StaffPhotoController;
use App\Modules\Identity\Http\Controllers\UserPermissionController;
use App\Modules\Identity\Http\Controllers\UserRoleController;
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

    // Roles and permissions (task 2.2)
    Route::get('role-permissions', [RolePermissionController::class, 'index'])->name('identity.role-permissions.index');
    Route::patch('role-permissions/{role}', [RolePermissionController::class, 'update'])
        ->middleware('password.confirm')->name('identity.role-permissions.update');

    Route::post('staff/{staff}/roles', [UserRoleController::class, 'store'])->name('identity.user-roles.assign');
    Route::delete('staff/{staff}/roles/{role}', [UserRoleController::class, 'destroy'])->name('identity.user-roles.remove');

    Route::post('staff/{staff}/permissions/grant', [UserPermissionController::class, 'grant'])->name('identity.user-permissions.grant');
    Route::post('staff/{staff}/permissions/revoke', [UserPermissionController::class, 'revoke'])
        ->middleware('password.confirm')->name('identity.user-permissions.revoke');
    Route::post('staff/{staff}/permissions/reset', [UserPermissionController::class, 'reset'])
        ->middleware('password.confirm')->name('identity.user-permissions.reset');

    // Guardians
    Route::post('guardians', [GuardianController::class, 'store'])->name('guardians.store');
    Route::get('guardians/{guardian}/edit', [GuardianController::class, 'edit'])->name('guardians.edit');
    Route::patch('guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');

    // Per-student guardian management
    Route::get('students/{student}/guardians/search', [GuardianStudentController::class, 'search'])->name('students.guardians.search');
    Route::post('students/{student}/guardians', [GuardianStudentController::class, 'link'])->name('students.guardians.link');
    Route::delete('students/{student}/guardians/{guardian}', [GuardianStudentController::class, 'unlink'])->name('students.guardians.unlink');
});
