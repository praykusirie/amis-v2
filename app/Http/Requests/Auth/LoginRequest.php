<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Modules\Identity\Support\PortalIdentifier;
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
            // Staff sign in with an email, parents with an email or a phone number (the field keeps its old name).
            'email' => ['required', 'string', 'max:150'],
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

        $user = PortalIdentifier::userFor($this->string('email')->toString());

        $hash = $user ? $user->password : self::DUMMY_HASH;
        $valid = Hash::check($this->string('password'), $hash);

        if (! $user || ! $valid) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->emailThrottleKey(), 3600);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Your account has been deactivated. Please contact the school office.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $user;
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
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
        return Str::transliterate($this->identifierKey().'|'.$this->ip());
    }

    protected function emailThrottleKey(): string
    {
        return Str::transliterate($this->identifierKey());
    }

    /** One key however a phone number is typed (0712..., +255712...), so changing the format does not reset the limit. */
    private function identifierKey(): string
    {
        $raw = $this->string('email')->toString();

        return Str::lower(PortalIdentifier::parse($raw)['value'] ?? $raw);
    }
}
