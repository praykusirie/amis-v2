<?php

use App\Http\Middleware\NoStoreNoReferrer;
use App\Modules\Identity\Http\Controllers\GuardianController;
use App\Modules\Identity\Http\Controllers\GuardianStudentController;
use App\Modules\Identity\Http\Controllers\PortalActivationController;
use App\Modules\Identity\Http\Controllers\PortalInviteController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\RolePermissionController;
use App\Modules\Identity\Http\Controllers\StaffController;
use App\Modules\Identity\Http\Controllers\StaffPhotoController;
use App\Modules\Identity\Http\Controllers\StaffSectionController;
use App\Modules\Identity\Http\Controllers\UserPermissionController;
use App\Modules\Identity\Http\Controllers\UserRoleController;
use Illuminate\Support\Facades\Route;

// The page where a parent opens their account (guests only). Throttled; every refusal reads the same.
Route::middleware(['web', 'guest', NoStoreNoReferrer::class])->group(function () {
    Route::get('portal/activate', [PortalActivationController::class, 'create'])->name('portal.activate');
    Route::get('portal/activate/{token}', [PortalActivationController::class, 'link'])->name('portal.activate.link');
    Route::post('portal/activate', [PortalActivationController::class, 'store'])->middleware('throttle:portal-activation')->name('portal.activate.store');
});

Route::middleware(['web', 'auth'])->group(function () {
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
        ->middleware(['password.confirm', 'throttle:role-admin'])->name('identity.role-permissions.update');

    // Custom roles (delegated roles, P2): create, edit, delete. Password-confirmed and throttled.
    Route::get('roles', [RoleController::class, 'index'])->name('identity.roles.index');
    Route::get('roles/create', [RoleController::class, 'create'])->name('identity.roles.create');
    Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('identity.roles.edit');
    Route::middleware(['password.confirm', 'throttle:role-admin'])->group(function () {
        Route::post('roles', [RoleController::class, 'store'])->name('identity.roles.store');
        Route::patch('roles/{role}', [RoleController::class, 'update'])->name('identity.roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('identity.roles.destroy');
    });

    Route::post('staff/{staff}/roles', [UserRoleController::class, 'store'])->name('identity.user-roles.assign');
    Route::delete('staff/{staff}/roles/{role}', [UserRoleController::class, 'destroy'])->name('identity.user-roles.remove');

    Route::post('staff/{staff}/permissions/grant', [UserPermissionController::class, 'grant'])
        ->middleware('throttle:role-delegate')->name('identity.user-permissions.grant');
    Route::post('staff/{staff}/permissions/revoke', [UserPermissionController::class, 'revoke'])
        ->middleware(['password.confirm', 'throttle:role-delegate'])->name('identity.user-permissions.revoke');
    Route::post('staff/{staff}/permissions/reset', [UserPermissionController::class, 'reset'])
        ->middleware(['password.confirm', 'throttle:role-delegate'])->name('identity.user-permissions.reset');

    // Sections of a person (delegated roles P4): admin, or a head or deputy for people below them. Throttled; the ladder decides.
    Route::put('staff/{staff}/sections', [StaffSectionController::class, 'update'])
        ->middleware('throttle:role-delegate')->name('identity.staff.sections.update');

    // Guardians
    Route::post('guardians', [GuardianController::class, 'store'])->name('guardians.store');
    Route::get('guardians/{guardian}/edit', [GuardianController::class, 'edit'])->name('guardians.edit');
    Route::patch('guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');

    // Parent portal access: who may sign in (7a-1). The invitation secret is shown once and never stored.
    Route::get('portal-access', [PortalInviteController::class, 'index'])->name('portal-access.index');
    Route::post('guardians/{guardian}/portal-invites', [PortalInviteController::class, 'store'])->name('guardians.portal-invites.store');
    Route::delete('guardians/{guardian}/portal-invites', [PortalInviteController::class, 'destroy'])->name('guardians.portal-invites.destroy');
    Route::post('guardians/{guardian}/portal-link-staff', [PortalInviteController::class, 'linkStaff'])->name('guardians.portal-link-staff');

    // Per-student guardian management
    Route::get('students/{student}/guardians/search', [GuardianStudentController::class, 'search'])->name('students.guardians.search');
    Route::post('students/{student}/guardians', [GuardianStudentController::class, 'link'])->name('students.guardians.link');
    Route::delete('students/{student}/guardians/{guardian}', [GuardianStudentController::class, 'unlink'])->name('students.guardians.unlink');
});
