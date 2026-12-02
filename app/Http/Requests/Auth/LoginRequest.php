<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Bcrypt hash used when the email is not found, so Hash::check always
     * runs regardless of whether the user exists (timing equalization).
     */
    private const DUMMY_HASH = '$2y$12$hdd5tZAtdNwPW.wwusBpM.alfHXnYJUjCvszzlUVjP0W6yjZV303C';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Verify credentials and return the matching User without logging them in.
     *
     * @throws ValidationException
     */
    public function attemptUser(): User
    {
        $this->ensureIsNotRateLimited();

        $user = User::where('email', $this->string('email'))->first();

        // Always call Hash::check — against the real hash when the user exists,
        // against DUMMY_HASH otherwise — so the response time is the same in
        // both cases and an attacker cannot enumerate valid email addresses.
        $hash = $user ? $user->password : self::DUMMY_HASH;
        $valid = Hash::check($this->string('password'), $hash);

        if (! $user || ! $valid) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->emailThrottleKey(), 3600);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // Clear per-email|ip on success; never clear the per-email (IP-independent) key
        RateLimiter::clear($this->throttleKey());

        return $user;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        // Per-email IP-independent account lockout (20/hr): cycling IPs cannot bypass this
        if (RateLimiter::tooManyAttempts($this->emailThrottleKey(), 20)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Please contact the school office.',
            ]);
        }

        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    protected function emailThrottleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')));
    }
}
