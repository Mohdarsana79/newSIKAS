<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class OtpPasswordResetController extends Controller
{
    public function showForgotPassword()
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $normalizedEmail = $this->normalizeEmail((string) $request->input('email'));
        $user = $this->findUserByEmail($normalizedEmail);

        if (! $user) {
            return response()->json([
                'message' => 'Jika email terdaftar pada sistem, kode OTP telah dikirim ke email Anda.',
            ]);
        }

        $otp = (string) random_int(100000, 999999);
        $storedEmail = $this->normalizeEmail((string) $user->email);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $storedEmail],
            [
                'token' => Hash::make($otp),
                'created_at' => now(),
            ]
        );

        RateLimiter::clear($this->attemptKey($storedEmail));

        try {
            Mail::to($user->email)->send(new OtpMail($otp));

            return response()->json([
                'message' => 'Jika email terdaftar pada sistem, kode OTP telah dikirim ke email Anda.',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Gagal mengirim OTP. Pastikan koneksi internet stabil dan port SMTP tidak diblokir.',
            ], 422);
        }
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
        ]);

        $email = $this->normalizeEmail((string) $request->input('email'));
        $validation = $this->validateOtpForEmail($email, (string) $request->input('otp'));

        if (! $validation['valid']) {
            return response()->json(['message' => $validation['message']], $validation['status']);
        }

        return response()->json(['message' => 'Kode OTP berhasil diverifikasi.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->symbols()],
        ]);

        $email = $this->normalizeEmail((string) $request->input('email'));
        $validation = $this->validateOtpForEmail($email, (string) $request->input('otp'));

        if (! $validation['valid']) {
            return response()->json(['message' => $validation['message']], $validation['status']);
        }

        $user = $this->findUserByEmail($email);
        if (! $user) {
            return response()->json(['message' => 'Sesi tidak valid atau telah kedaluwarsa.'], 422);
        }

        $user->password = Hash::make((string) $request->input('password'));
        $user->save();

        $this->deleteOtpTokens($email);
        RateLimiter::clear($this->attemptKey($email));

        app(ActivityLogger::class)->logAuthEvent(
            $request,
            'password_reset',
            'Mereset kata sandi akun melalui OTP email',
            $user,
            ActivityLog::SEVERITY_CRITICAL,
            ['method' => 'email_otp'],
        );

        return response()->json(['message' => 'Password berhasil diubah. Silakan login kembali.']);
    }

    /**
     * @return array{valid: bool, status?: int, message?: string}
     */
    protected function validateOtpForEmail(string $email, string $otp): array
    {
        $attemptKey = $this->attemptKey($email);
        $maxAttempts = max(1, (int) config('security.otp.max_attempts', 5));
        $ttlMinutes = max(1, (int) config('security.otp.ttl_minutes', 15));

        if (RateLimiter::tooManyAttempts($attemptKey, $maxAttempts)) {
            return $this->otpLockoutFailure($email);
        }

        $record = DB::table('password_reset_tokens')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        $isExpired = ! $record || Carbon::parse($record->created_at)->addMinutes($ttlMinutes)->isPast();
        $matches = ! $isExpired && Hash::check($otp, (string) $record->token);

        if (! $matches) {
            RateLimiter::hit($attemptKey, $ttlMinutes * 60);

            if (RateLimiter::attempts($attemptKey) >= $maxAttempts) {
                return $this->otpLockoutFailure($email);
            }

            if ($record && $isExpired) {
                $this->deleteOtpTokens($email);

                return [
                    'valid' => false,
                    'status' => 422,
                    'message' => 'Kode OTP telah kedaluwarsa. Silakan minta kode baru.',
                ];
            }

            return [
                'valid' => false,
                'status' => 422,
                'message' => 'Kode OTP salah atau tidak valid.',
            ];
        }

        return ['valid' => true];
    }

    /**
     * @return array{valid: false, status: int, message: string}
     */
    protected function otpLockoutFailure(string $email): array
    {
        $this->deleteOtpTokens($email);

        return [
            'valid' => false,
            'status' => 429,
            'message' => 'Terlalu banyak percobaan OTP gagal. Kode OTP telah dibatalkan, silakan minta kode baru.',
        ];
    }

    protected function deleteOtpTokens(string $email): void
    {
        DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$email])->delete();
    }

    protected function findUserByEmail(string $normalizedEmail): ?User
    {
        return User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
    }

    protected function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    protected function attemptKey(string $normalizedEmail): string
    {
        return 'otp-verify:'.sha1($normalizedEmail);
    }
}
