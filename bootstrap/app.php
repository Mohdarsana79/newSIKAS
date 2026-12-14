<?php

use App\Exceptions\ExternalStorageNotReadyException;
use App\Http\Middleware\BlockScraperBots;
use App\Http\Middleware\CheckNpsnLicense;
use App\Http\Middleware\DetectVariant;
use App\Http\Middleware\EnforceModulePermissions;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordUserActivity;
use App\Http\Middleware\ResolveViteHotAssetMode;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',

    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            BlockScraperBots::class,
            ResolveViteHotAssetMode::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            CheckNpsnLicense::class,
            RecordUserActivity::class,
            EnforceModulePermissions::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'variant' => DetectVariant::class,
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ExternalStorageNotReadyException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'error_code' => $e->errorCode,
                    'message' => $e->getMessage(),
                    'configured_path' => $e->configuredPath,
                ], 422);
            }

            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withErrors(['external_storage' => $e->getMessage()]);
        });
    })->create();

// Deteksi folder konfigurasi aman (.env di C:\ProgramData\SIKAS pada Windows atau /etc/newsikas pada Linux)
if (! $app->runningUnitTests()) {
    if (PHP_OS_FAMILY === 'Windows') {
        $programData = getenv('ProgramData') ?: ($_SERVER['ProgramData'] ?? 'C:\ProgramData');
        $secureDir = rtrim($programData, '\\/').DIRECTORY_SEPARATOR.'SIKAS';
    } else {
        $secureEnvDir = getenv('SIKAS_SECURE_ENV_DIR') ?: ($_SERVER['SIKAS_SECURE_ENV_DIR'] ?? '/etc/newsikas');
        $secureDir = rtrim((string) $secureEnvDir, '\\/');
    }

    if ($secureDir !== '' && file_exists($secureDir.DIRECTORY_SEPARATOR.'.env')) {
        $app->useEnvironmentPath($secureDir);
    }
}

return $app;
