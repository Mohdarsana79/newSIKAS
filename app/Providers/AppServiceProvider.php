<?php

namespace App\Providers;

use App\Http\Requests\Auth\LoginRequest;
use App\Services\RekapPajakSettingService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RekapPajakSettingService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->shouldForceHttps()) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        RateLimiter::for('login', function (Request $request) {
            $maxAttempts = max(1, (int) config('security.login.route_max_attempts', 30));

            return Limit::perMinute($maxAttempts)
                ->by((string) ($request->ip() ?: 'unknown'))
                ->response(function (Request $request, array $headers) {
                    $retryAfter = max(1, (int) ($headers['Retry-After'] ?? LoginRequest::lockoutDecaySeconds()));

                    if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                        return response()->json([
                            'message' => LoginRequest::LOCKOUT_MESSAGE,
                            'retry_after' => $retryAfter,
                        ], 429, $headers);
                    }

                    return redirect()->route('login')
                        ->withInput($request->only('username', 'remember'))
                        ->with(LoginRequest::LOCKOUT_SESSION_KEY, $retryAfter)
                        ->withErrors([
                            'username' => LoginRequest::LOCKOUT_MESSAGE,
                        ]);
                });
        });
    }

    /**
     * Determine whether generated URLs should be forced to HTTPS without breaking local/LAN HTTP access.
     */
    protected function shouldForceHttps(): bool
    {
        if (config('app.force_https')) {
            return true;
        }

        if (app()->runningInConsole() || ! app()->environment('production')) {
            return false;
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            return false;
        }

        $host = request()->getHost();

        return $host !== '' && ! $this->isLocalOrLanHost($host);
    }

    protected function isLocalOrLanHost(string $host): bool
    {
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return false;
    }
}
