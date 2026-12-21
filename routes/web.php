<?php

use App\Config\VariantConfig;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AiCopilotTtsController;
use App\Http\Controllers\ArkasAgentController;
use App\Http\Controllers\ArkasBkuAutofillController;
use App\Http\Controllers\ArkasRkasAutofillController;
use App\Http\Controllers\BapController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\KwitansiTemplateController;
use App\Http\Controllers\NetworkSettingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PbdArkasController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicTransparansiController;
use App\Http\Controllers\RekeningKoranController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\SekolahProfileController;
use App\Http\Controllers\SpjTemplateController;
use App\Http\Controllers\SystemUpdateController;
use App\Http\Controllers\UserManagementController;
use App\Http\Middleware\CheckNpsnLicense;
use App\Http\Middleware\EnforceModulePermissions;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordUserActivity;
use App\Http\Middleware\VerifyArkasAgentCredentials;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\WelcomeSummaryService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function (WelcomeSummaryService $welcomeSummary) {
    $hasUsers = false;
    try {
        if (Schema::hasTable('users')) {
            $hasUsers = User::count() > 0;
        }
    } catch (Throwable) {
        $hasUsers = false;
    }

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'hasUsers' => $hasUsers,
        'welcomeData' => $welcomeSummary->buildSummary(),
    ]);
});

// Portal Transparansi BOSP Publik (dapat diakses masyarakat tanpa login)
Route::get('/transparansi', [PublicTransparansiController::class, 'index'])
    ->name('transparansi.index');

Route::middleware('throttle:60,1')
    ->prefix('api/public/transparansi')
    ->name('api.public.transparansi.')
    ->group(function () {
        Route::get('/data', [PublicTransparansiController::class, 'data'])->name('data');
        Route::get('/rka-tahapan', [PublicTransparansiController::class, 'rkaTahapan'])->name('rka-tahapan');
    });

Route::view('/license-invalid', 'errors.license')->name('license.invalid');

// Endpoint pelacakan progres restore (bebas session/DB middleware agar tetap aktif saat public schema di-drop & dipulihkan)
Route::get('/backup/restore-progress/{restoreId}', [DatabaseController::class, 'restoreProgress'])
    ->where('restoreId', '[A-Za-z0-9._-]+')
    ->middleware('throttle:60,1')
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        HandleInertiaRequests::class,
        CheckNpsnLicense::class,
        RecordUserActivity::class,
        EnforceModulePermissions::class,
    ])
    ->name('backup.restore-progress');

// Endpoint pelacakan progres pembaharuan aplikasi (bebas session/DB middleware agar merespons cepat saat server restart)
Route::get('/pembaharuan/progress/{updateId}', [SystemUpdateController::class, 'progress'])
    ->where('updateId', '[A-Za-z0-9._-]+')
    ->middleware('throttle:60,1')
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        HandleInertiaRequests::class,
        CheckNpsnLicense::class,
        RecordUserActivity::class,
        EnforceModulePermissions::class,
    ])
    ->name('system-update.progress');

// Endpoint Pairing 6 Digit stateless untuk standalone SIKAS-ARKAS-Helper.exe (tanpa file .json)
Route::post('/arkas-agent/helper/pair', [ArkasRkasAutofillController::class, 'pair'])
    ->name('arkas-agent.helper-pair')
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        HandleInertiaRequests::class,
        RecordUserActivity::class,
        EnforceModulePermissions::class,
    ]);

// Endpoint Agent Sync Laptop ARKAS (autentikasi via X-Arkas-Sync-Token + X-Arkas-Sync-Pin + rate limiter)
Route::prefix('arkas-agent')
    ->name('arkas-agent.')
    ->withoutMiddleware([
        StartSession::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        PreventRequestForgery::class,
        HandleInertiaRequests::class,
        RecordUserActivity::class,
        EnforceModulePermissions::class,
    ])
    ->middleware([VerifyArkasAgentCredentials::class])
    ->group(function () {
        Route::post('/ping', [ArkasAgentController::class, 'ping'])->name('ping');
        Route::post('/upload/init', [ArkasAgentController::class, 'uploadInit'])->name('upload-init');
        Route::post('/upload/chunk', [ArkasAgentController::class, 'uploadChunk'])->name('upload-chunk');
        Route::post('/upload/finalize', [ArkasAgentController::class, 'uploadFinalize'])->name('upload-finalize');

        // Auto-Fill RKAS helper endpoints (SIKAS -> ARKAS 4 UI Automation)
        Route::get('/rkas/options', [ArkasRkasAutofillController::class, 'options'])->name('rkas-options');
        Route::get('/rkas/queue', [ArkasRkasAutofillController::class, 'queue'])->name('rkas-queue');
        Route::post('/rkas/progress', [ArkasRkasAutofillController::class, 'progress'])->name('rkas-progress');
        Route::get('/rkas/profile', [ArkasRkasAutofillController::class, 'profile'])->name('rkas-profile');

        // Auto-Fill BKU / Penatausahaan helper endpoints (v2)
        Route::get('/bku/options', [ArkasBkuAutofillController::class, 'options'])->name('bku-options');
        Route::get('/bku/queue', [ArkasBkuAutofillController::class, 'queue'])->name('bku-queue');
        Route::post('/bku/progress', [ArkasBkuAutofillController::class, 'progress'])->name('bku-progress');
    });

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/dashboard/data', [DashboardController::class, 'getDashboardNewData'])->middleware(['auth', 'verified'])->name('dashboard.data');

Route::middleware('auth')->group(function () {
    Route::get('/kop-media/{filename}', [SekolahProfileController::class, 'serveKopMedia'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->withoutMiddleware([EnforceModulePermissions::class, RecordUserActivity::class])
        ->name('kop-media.show');

    Route::get('/bap-media/{filename}', [BapController::class, 'serveBapMedia'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->withoutMiddleware([EnforceModulePermissions::class, RecordUserActivity::class])
        ->name('bap-media.show');

    Route::get('/rekening-koran-media/{filename}', [RekeningKoranController::class, 'serveLogoMedia'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->withoutMiddleware([EnforceModulePermissions::class, RecordUserActivity::class])
        ->name('rekening-koran-media.show');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy'); // Replaced by Security
    Route::post('/profile/toggle-security', [ProfileController::class, 'toggleSecurity'])->name('profile.toggle-security');
    Route::post('/profile/generate-security-code', [ProfileController::class, 'generateSecurityCode'])->name('profile.generate-security-code');
    Route::post('/profile/deepseek-settings', [ProfileController::class, 'updateDeepSeekSettings'])->name('profile.deepseek-settings');
    Route::post('/profile/deepseek-test', [ProfileController::class, 'testDeepSeekConnection'])->name('profile.deepseek-test');
    Route::post('/profile/ai-settings', [ProfileController::class, 'updateAiSettings'])->name('profile.ai-settings');
    Route::post('/profile/ai-test', [ProfileController::class, 'testAiConnection'])
        ->middleware('throttle:15,1')
        ->name('profile.ai-test');
    Route::post('/profile/tts-settings', [ProfileController::class, 'updateTtsSettings'])->name('profile.tts-settings');
    Route::post('/profile/tts-test', [ProfileController::class, 'testTtsConnection'])->name('profile.tts-test');

    Route::get('/api/ai/copilot/tts-config', [AiCopilotTtsController::class, 'config'])
        ->withoutMiddleware([RecordUserActivity::class])
        ->name('api.ai.copilot.tts-config');
    Route::post('/api/ai/copilot/tts', [AiCopilotTtsController::class, 'synthesize'])
        ->middleware('throttle:30,1')
        ->withoutMiddleware([RecordUserActivity::class])
        ->name('api.ai.copilot.tts');
    Route::post('/api/ai/copilot/tts/stream', [AiCopilotTtsController::class, 'stream'])
        ->middleware('throttle:30,1')
        ->withoutMiddleware([RecordUserActivity::class])
        ->name('api.ai.copilot.tts-stream');

    Route::prefix('api/notifications')->name('api.notifications.')->group(function () {
        Route::get('/unified', [NotificationController::class, 'getUnifiedNotifications'])->name('unified');
        Route::post('/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
    });

    Route::prefix('log-aktivitas')->name('activity-logs.')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('index');
        Route::get('/export', [ActivityLogController::class, 'export'])->name('export');
        Route::post('/prune', [ActivityLogController::class, 'prune'])->name('prune');
    });

    Route::middleware(['role:bendahara'])->group(function () {
        Route::get('/management-role', [UserManagementController::class, 'page'])->name('management-role.index');
        Route::post('/management-role/roles', [RoleManagementController::class, 'store'])->name('management-role.roles.store');
        Route::put('/management-role/roles/{role}', [RoleManagementController::class, 'update'])->name('management-role.roles.update');
        Route::delete('/management-role/roles/{role}', [RoleManagementController::class, 'destroy'])->name('management-role.roles.destroy');

        Route::get('/user-management', [UserManagementController::class, 'index'])->name('user-management.index');
        Route::post('/user-management', [UserManagementController::class, 'store'])->name('user-management.store');
        Route::put('/user-management/{id}', [UserManagementController::class, 'update'])->name('user-management.update');
        Route::put('/user-management/{id}/permissions', [UserManagementController::class, 'updatePermissions'])->name('user-management.permissions');
        Route::delete('/user-management/{id}', [UserManagementController::class, 'destroy'])->name('user-management.destroy');
    });

    Route::prefix('pembaharuan')->name('system-update.')->group(function () {
        Route::get('/', [SystemUpdateController::class, 'index'])->name('index');
        Route::get('/background-check', [SystemUpdateController::class, 'backgroundCheck'])->name('background-check');
        Route::post('/check', [SystemUpdateController::class, 'check'])->name('check');
        Route::post('/start-online', [SystemUpdateController::class, 'startOnline'])->name('start-online');
        Route::post('/upload-manual', [SystemUpdateController::class, 'uploadManual'])->name('upload-manual');
    });

    Route::middleware(['role:bendahara'])->prefix('pengaturan-jaringan')->name('network-settings.')->group(function () {
        Route::get('/', [NetworkSettingController::class, 'index'])->name('index');
        Route::post('/', [NetworkSettingController::class, 'update'])->name('update');
        Route::post('/firewall-open', [NetworkSettingController::class, 'openFirewall'])->name('firewall-open');
    });

    Route::prefix('api/kwitansi/templates')->name('api.kwitansi.templates.')->group(function () {
        Route::get('/', [KwitansiTemplateController::class, 'index'])->name('index');
        Route::get('/sample', [KwitansiTemplateController::class, 'downloadSample'])->name('sample');
        Route::post('/', [KwitansiTemplateController::class, 'store'])->name('store');
        Route::post('/{template}', [KwitansiTemplateController::class, 'update'])->whereNumber('template')->name('update');
        Route::delete('/{template}', [KwitansiTemplateController::class, 'destroy'])->whereNumber('template')->name('destroy');
        Route::get('/{template}/download', [KwitansiTemplateController::class, 'downloadSource'])->whereNumber('template')->name('download');
    });

    Route::prefix('pbd-arkas')->name('pbd-arkas.')->group(function () {
        Route::get('/', [PbdArkasController::class, 'index'])->name('index');
        Route::post('/plans', [PbdArkasController::class, 'storePlan'])->name('plans.store');
        Route::post('/plans/{plan}/upload-rapor', [PbdArkasController::class, 'uploadRapor'])->whereNumber('plan')->name('plans.upload-rapor');
        Route::patch('/plans/{plan}', [PbdArkasController::class, 'updatePlan'])->whereNumber('plan')->name('plans.update');
        Route::delete('/plans/{plan}', [PbdArkasController::class, 'destroyPlan'])->whereNumber('plan')->name('plans.destroy');

        Route::post('/plans/{plan}/rkjp', [PbdArkasController::class, 'storeRkjpItem'])->whereNumber('plan')->name('rkjp.store');
        Route::post('/plans/{plan}/rkjp/batch', [PbdArkasController::class, 'batchStoreRkjpItems'])->whereNumber('plan')->name('rkjp.batch');
        Route::put('/plans/{plan}/rkjp/{item}', [PbdArkasController::class, 'updateRkjpItem'])->whereNumber(['plan', 'item'])->name('rkjp.update');
        Route::delete('/plans/{plan}/rkjp/{item}', [PbdArkasController::class, 'destroyRkjpItem'])->whereNumber(['plan', 'item'])->name('rkjp.destroy');

        Route::post('/plans/{plan}/arkas', [PbdArkasController::class, 'storeArkasItem'])->whereNumber('plan')->name('arkas.store');
        Route::post('/plans/{plan}/arkas/batch', [PbdArkasController::class, 'batchStoreArkasItems'])->whereNumber('plan')->name('arkas.batch');
        Route::put('/plans/{plan}/arkas/{item}', [PbdArkasController::class, 'updateArkasItem'])->whereNumber(['plan', 'item'])->name('arkas.update');
        Route::delete('/plans/{plan}/arkas/{item}', [PbdArkasController::class, 'destroyArkasItem'])->whereNumber(['plan', 'item'])->name('arkas.destroy');

        Route::post('/plans/{plan}/ai/analyze-rapor', [PbdArkasController::class, 'aiAnalyzeRapor'])->whereNumber('plan')->name('ai.analyze-rapor');
        Route::post('/plans/{plan}/ai/suggest-rkjp', [PbdArkasController::class, 'aiSuggestRkjp'])->whereNumber('plan')->name('ai.suggest-rkjp');
        Route::post('/plans/{plan}/ai/suggest-arkas', [PbdArkasController::class, 'aiSuggestArkas'])->whereNumber('plan')->name('ai.suggest-arkas');
        Route::get('/ssh-search', [PbdArkasController::class, 'searchSsh'])->name('ssh-search');

        Route::get('/plans/{plan}/export/rkjp-pdf', [PbdArkasController::class, 'exportRkjpPdf'])->whereNumber('plan')->name('export.rkjp-pdf');
        Route::get('/plans/{plan}/export/arkas-pdf', [PbdArkasController::class, 'exportArkasPdf'])->whereNumber('plan')->name('export.arkas-pdf');
        Route::get('/plans/{plan}/export/excel', [PbdArkasController::class, 'exportExcel'])->whereNumber('plan')->name('export.excel');
    });

    Route::prefix('api/spj-templates/{type}')
        ->whereIn('type', SpjTemplate::TYPES)
        ->name('api.spj-templates.')
        ->group(function () {
            Route::get('/', [SpjTemplateController::class, 'index'])->name('index');
            Route::get('/sample', [SpjTemplateController::class, 'downloadSample'])->name('sample');
            Route::post('/', [SpjTemplateController::class, 'store'])->name('store');
            Route::post('/{template}', [SpjTemplateController::class, 'update'])->whereNumber('template')->name('update');
            Route::patch('/{template}/custom-values', [SpjTemplateController::class, 'updateCustomValues'])->whereNumber('template')->name('custom-values');
            Route::delete('/{template}', [SpjTemplateController::class, 'destroy'])->whereNumber('template')->name('destroy');
            Route::get('/{template}/download', [SpjTemplateController::class, 'downloadSource'])->whereNumber('template')->name('download');
        });

    foreach (VariantConfig::VARIANTS as $variant) {
        if ($variant === 'reguler') {
            Route::middleware(["variant:$variant"])
                ->group(base_path('routes/variant.php'));
        } else {
            $prefix = str_replace('_', '-', $variant);
            Route::middleware(["variant:$variant"])
                ->prefix($prefix)
                ->name("$prefix-")
                ->group(base_path('routes/variant.php'));
        }
    }
});

require __DIR__.'/auth.php';
