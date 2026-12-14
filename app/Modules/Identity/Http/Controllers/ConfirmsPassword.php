<?php

namespace App\Modules\Identity\Http\Controllers;

use Illuminate\Http\Request;

/** For routes where only some inputs need the password.confirm check. */
trait ConfirmsPassword
{
    private function passwordRecentlyConfirmed(Request $request): bool
    {
        return time() - (int) $request->session()->get('auth.password_confirmed_at', 0)
            < (int) config('auth.password_timeout', 10800);
    }
}
