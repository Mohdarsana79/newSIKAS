<?php

namespace App\Http\Middleware;

use App\Models\SekolahProfile;
use App\Services\ArkasEngineService;
use App\Services\ExternalStorageService;
use App\Services\SystemUpdaterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     * Menyertakan status autentikasi (auth/guest) agar transisi login/logout memicu
     * muat ulang peta route Ziggy penuh (@routes vs @routes('guest')).
     */
    public function version(Request $request): ?string
    {
        $baseVersion = (string) (parent::version($request) ?? '');
        $authScope = $request->user() ? 'auth' : 'guest';

        return $baseVersion !== '' ? "{$baseVersion}|{$authScope}" : $authScope;
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => function () use ($request) {
                    $user = $request->user();
                    if (! $user) {
                        return null;
                    }

                    $resolvedPermissions = $user->effectivePermissions();

                    return array_merge($user->toArray(), [
                        'role' => $user->role ?? 'bendahara',
                        'role_name' => $resolvedPermissions['role_name'],
                        'is_kepala_sekolah' => $user->isKepalaSekolah(),
                        'is_bendahara' => $user->isBendahara(),
                    ]);
                },
                'permissions' => function () use ($request) {
                    $user = $request->user();
                    if (! $user) {
                        return null;
                    }

                    $resolved = $user->effectivePermissions();

                    return [
                        'modules' => $resolved['modules'],
                        'abilities' => $resolved['abilities'],
                        'has_custom_override' => $resolved['has_custom_override'],
                    ];
                },
            ],
            'systemUpdate' => fn () => $request->user()
                ? app(SystemUpdaterService::class)->getSharedUpdateSummary()
                : null,
            'arkasStatus' => fn () => $request->user()
                ? app(ArkasEngineService::class)->getSharedStatusSummary()
                : null,
            'externalStorage' => fn () => $request->user()
                ? app(ExternalStorageService::class)->getSharedStatus()
                : null,
            'sekolah' => function () {
                try {
                    if (! Schema::hasTable('sekolahs')) {
                        return null;
                    }

                    $s = SekolahProfile::first();
                    if (! $s) {
                        return null;
                    }

                    return [
                        'id' => $s->id,
                        'nama_sekolah' => $s->nama_sekolah,
                        'npsn' => $s->npsn,
                        'kop_surat' => $s->kop_surat,
                        'kop_surat_upload' => $s->kop_surat_upload,
                        'kop_surat_builder' => $s->kop_surat_builder,
                        'kop_jenis' => $s->resolveActiveKopJenis(),
                        'kop_border' => $s->kop_border,
                        'kop_border_upload' => $s->kop_border_upload ?? 'none',
                        'kop_dokumen' => $s->kop_dokumen ?? [],
                        'kop_mode' => $s->kop_mode,
                        'kop_teks_html' => $s->kop_teks_html,
                        'logo_daerah' => $s->logo_daerah,
                        'logo_sekolah' => $s->logo_sekolah,
                    ];
                } catch (\Throwable) {
                    return null;
                }
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
                'error' => fn () => $request->session()->get('error'),
                'show_changelog' => fn () => $request->session()->get('show_changelog'),
                'arkas_sync_report' => fn () => $request->session()->get('arkas_sync_report'),
            ],
        ];
    }
}
