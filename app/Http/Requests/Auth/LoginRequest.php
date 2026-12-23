<?php

namespace App\Http\Requests\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public const LOCKOUT_MESSAGE = 'Batas kesalahan login maksimal 3 kali, tunggu selama 1 menit setelah itu coba lagi.';

    public const LOCKOUT_SESSION_KEY = 'login_lockout_seconds';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public static function maxFailedAttempts(): int
    {
        return max(1, (int) config('security.login.max_attempts', 3));
    }

    public static function lockoutDecaySeconds(): int
    {
        return max(1, (int) config('security.login.decay_seconds', 60));
    }

    public static function ipThrottleKeyFor(?string $ip): string
    {
        return 'login-failed-ip:'.($ip ?: 'unknown');
    }

    public static function ipLockoutKeyFor(?string $ip): string
    {
        return 'login-locked-ip:'.($ip ?: 'unknown');
    }

    public static function remainingLockoutSecondsForIp(?string $ip): int
    {
        $key = self::ipLockoutKeyFor($ip);

        if (! RateLimiter::tooManyAttempts($key, 1)) {
            return 0;
        }

        return max(0, RateLimiter::availableIn($key));
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $rawInput = trim((string) $this->username);
        $identifier = preg_match('/^[0-9\s]+$/', $rawInput)
            ? (preg_replace('/\s+/', '', $rawInput) ?? $rawInput)
            : $rawInput;

        $user = User::where('username', $identifier)
            ->orWhere('email', $identifier)
            ->first();

        if (! $user) {
            app(ActivityLogger::class)->logAuthEvent(
                $this,
                'login_failed',
                'Gagal login: username tidak terdaftar',
                null,
                ActivityLog::SEVERITY_WARNING,
                ['reason' => 'username_not_found'],
                $identifier,
            );

            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'username' => 'Username tidak terdaftar.',
            ]);
        }

        if (! Hash::check($this->password, $user->password)) {
            app(ActivityLogger::class)->logAuthEvent(
                $this,
                'login_failed',
                'Gagal login: kata sandi salah',
                $user,
                ActivityLog::SEVERITY_WARNING,
                ['reason' => 'invalid_password'],
                $identifier,
            );

            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'password' => 'Password salah.',
            ]);
        }

        Auth::login($user, $this->boolean('remember'));
        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->ipThrottleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! $this->isLockedOut()) {
            return;
        }

        $this->throwLockoutException();
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower(trim((string) $this->string('username'))).'|'.$this->ip());
    }

    public function ipThrottleKey(): string
    {
        return self::ipThrottleKeyFor($this->ip());
    }

    public function lockoutKey(): string
    {
        return 'login-locked:'.$this->throttleKey();
    }

    public function ipLockoutKey(): string
    {
        return self::ipLockoutKeyFor($this->ip());
    }

    protected function isLockedOut(): bool
    {
        $maxAttempts = self::maxFailedAttempts();

        return RateLimiter::tooManyAttempts($this->lockoutKey(), 1)
            || RateLimiter::tooManyAttempts($this->ipLockoutKey(), 1)
            || RateLimiter::tooManyAttempts($this->throttleKey(), $maxAttempts)
            || RateLimiter::tooManyAttempts($this->ipThrottleKey(), $maxAttempts);
    }

    /**
     * Record a failed login attempt and immediately lock login on reaching the maximum limit.
     *
     * @throws ValidationException
     */
    protected function recordFailedAttempt(): void
    {
        $decay = self::lockoutDecaySeconds();
        $maxAttempts = self::maxFailedAttempts();

        RateLimiter::hit($this->throttleKey(), $decay);
        RateLimiter::hit($this->ipThrottleKey(), $decay);

        if (
            RateLimiter::tooManyAttempts($this->throttleKey(), $maxAttempts)
            || RateLimiter::tooManyAttempts($this->ipThrottleKey(), $maxAttempts)
        ) {
            RateLimiter::clear($this->throttleKey());
            RateLimiter::clear($this->ipThrottleKey());
            RateLimiter::hit($this->lockoutKey(), $decay);
            RateLimiter::hit($this->ipLockoutKey(), $decay);

            $this->throwLockoutException();
        }
    }

    /**
     * @throws ValidationException
     */
    protected function throwLockoutException(): never
    {
        event(new Lockout($this));

        $seconds = max(
            1,
            RateLimiter::availableIn($this->lockoutKey()),
            RateLimiter::availableIn($this->ipLockoutKey()),
            RateLimiter::availableIn($this->throttleKey()),
            RateLimiter::availableIn($this->ipThrottleKey()),
        );

        app(ActivityLogger::class)->logAuthEvent(
            $this,
            'login_failed',
            'Gagal login: terlalu banyak percobaan (rate limit lockout)',
            null,
            ActivityLog::SEVERITY_CRITICAL,
            ['reason' => 'rate_limited', 'retry_after_seconds' => $seconds],
            trim((string) $this->username),
        );

        if ($this->hasSession()) {
            $this->session()->flash(self::LOCKOUT_SESSION_KEY, $seconds);
        }

        throw ValidationException::withMessages([
            'username' => self::LOCKOUT_MESSAGE,
        ]);
    }
}
