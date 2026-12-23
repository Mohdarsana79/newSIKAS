<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        $lockoutSeconds = max(
            (int) session(LoginRequest::LOCKOUT_SESSION_KEY, 0),
            LoginRequest::remainingLockoutSecondsForIp($request->ip()),
        );

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'lockoutSeconds' => $lockoutSeconds,
            'lockoutMessage' => $lockoutSeconds > 0 ? LoginRequest::LOCKOUT_MESSAGE : null,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = Auth::user();

        if ($user->is_security_code_enabled) {
            $rawSecurityCode = $request->input('security_code');

            if ($rawSecurityCode === null || $rawSecurityCode === '') {
                Auth::logout();
                // Send a generic error key that the frontend can detect to show the modal
                throw ValidationException::withMessages([
                    'two_factor_required' => true,
                ]);
            }

            if (! is_string($rawSecurityCode) || trim($rawSecurityCode) === '') {
                Auth::logout();

                throw ValidationException::withMessages([
                    'security_code' => 'Kode keamanan yang Anda masukkan salah.',
                ]);
            }

            $userKey = 'login-2fa-user:'.$user->id;
            $ipUserKey = 'login-2fa:'.$user->id.'|'.$request->ip();
            $maxAttempts = max(1, (int) config('security.two_factor.max_attempts', 5));
            $decaySeconds = max(60, (int) config('security.two_factor.decay_seconds', 900));

            if (RateLimiter::tooManyAttempts($userKey, $maxAttempts) || RateLimiter::tooManyAttempts($ipUserKey, $maxAttempts)) {
                Auth::logout();

                app(ActivityLogger::class)->logAuthEvent(
                    $request,
                    'login_failed',
                    'Gagal login: akun terkunci sementara akibat batas percobaan 2FA terlampaui',
                    $user,
                    ActivityLog::SEVERITY_WARNING,
                    ['reason' => 'two_factor_locked'],
                );

                $seconds = max(RateLimiter::availableIn($userKey), RateLimiter::availableIn($ipUserKey));

                throw ValidationException::withMessages([
                    'security_code' => "Terlalu banyak percobaan kode keamanan. Coba lagi dalam {$seconds} detik.",
                ]);
            }

            if (! $this->verifySecurityCode($user, $rawSecurityCode)) {
                RateLimiter::hit($userKey, $decaySeconds);
                RateLimiter::hit($ipUserKey, $decaySeconds);
                Auth::logout();

                app(ActivityLogger::class)->logAuthEvent(
                    $request,
                    'login_failed',
                    'Gagal login: kode keamanan 2FA salah',
                    $user,
                    ActivityLog::SEVERITY_WARNING,
                    ['reason' => 'invalid_security_code'],
                );

                throw ValidationException::withMessages([
                    'security_code' => 'Kode keamanan yang Anda masukkan salah.',
                ]);
            }

            RateLimiter::clear($userKey);
            RateLimiter::clear($ipUserKey);
        }

        $request->session()->regenerate();
        $request->session()->flash('show_changelog', true);

        app(ActivityLogger::class)->logAuthEvent(
            $request,
            'login',
            'Masuk ke aplikasi SIKAS',
            $user,
            ActivityLog::SEVERITY_INFO,
            ['two_factor_used' => (bool) $user->is_security_code_enabled],
        );

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($user) {
            app(ActivityLogger::class)->logAuthEvent(
                $request,
                'logout',
                'Keluar dari aplikasi SIKAS',
                $user,
                ActivityLog::SEVERITY_INFO,
            );
        }

        return redirect('/');
    }

    /**
     * Memverifikasi kode keamanan 2FA berbasis hash dan melakukan auto-upgrade
     * apabila masih tersimpan dalam format plaintext legacy.
     */
    protected function verifySecurityCode(User $user, string $providedCode): bool
    {
        $stored = (string) ($user->security_code ?? '');
        if ($stored === '' || $providedCode === '') {
            return false;
        }

        if ((Hash::info($stored)['algoName'] ?? 'unknown') !== 'unknown') {
            return Hash::check($providedCode, $stored);
        }

        if (hash_equals($stored, $providedCode)) {
            $user->forceFill([
                'security_code' => Hash::make($providedCode),
            ])->save();

            return true;
        }

        return false;
    }
}
