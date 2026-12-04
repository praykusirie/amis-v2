<?php

use Illuminate\Support\Facades\Route;

// Identity module routes will be added in task 2.2 (per-user grant/revoke UI).
Route::middleware(['web', 'auth', 'verified'])->group(function () {
    //
});
