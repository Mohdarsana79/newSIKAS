<?php

namespace App\Config;

use App\Models\SpjTemplate;
use Illuminate\Support\Str;

class PermissionCatalog
{
    public const LEVEL_NONE = 'none';

    public const LEVEL_READ = 'read';

    public const LEVEL_WRITE = 'write';

    /**
     * Daftar modul aplikasi yang dapat diatur hak aksesnya oleh Bendahara.
     *
     * @return array<int, array{key: string, label: string, group: string, description: string, supports_write: bool}>
     */
    public static function modules(): array
    {
        return [
            // Menu Utama
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'group' => 'Menu Utama',
                'description' => 'Ringkasan pagu, realisasi bulanan, tren tahunan, dan kalender keuangan.',
                'supports_write' => false,
            ],
            [
                'key' => 'penganggaran',
                'label' => 'Penganggaran & RKAS',
                'group' => 'Menu Utama',
                'description' => 'Data penganggaran tahunan, RKAS awal, dan RKAS perubahan.',
                'supports_write' => true,
            ],
            [
                'key' => 'penatausahaan',
                'label' => 'Penatausahaan & BKU',
                'group' => 'Menu Utama',
                'description' => 'Penerimaan dana, Buku Kas Umum (BKU), pajak, audit BKU, dan rekapitulasi.',
                'supports_write' => true,
            ],
            [
                'key' => 'sts',
                'label' => 'Status STS',
                'group' => 'Menu Utama',
                'description' => 'Pencatatan dan pelaporan Surat Tanda Setoran.',
                'supports_write' => true,
            ],
            [
                'key' => 'arkas_tools',
                'label' => 'Arkas Tools',
                'group' => 'Menu Utama',
                'description' => 'Pencarian barang/rekening ARKAS, sinkronisasi referensi, dan diagnostik.',
                'supports_write' => true,
            ],
            [
                'key' => 'referensi_kode',
                'label' => 'Referensi Kode',
                'group' => 'Menu Utama',
                'description' => 'Daftar referensi kode kegiatan dan rekening belanja.',
                'supports_write' => true,
            ],
            [
                'key' => 'pbd_arkas',
                'label' => 'PBD ARKAS (RKJP & Rancangan)',
                'group' => 'Menu Utama',
                'description' => 'Perencanaan Berbasis Data dari Rapor Pendidikan, penyusunan RKJP/RKT, dan Lembar Kerja ARKAS.',
                'supports_write' => true,
            ],
            [
                'key' => 'sarpras',
                'label' => 'Sarpras & KIR',
                'group' => 'Menu Utama',
                'description' => 'Master ruangan, inventaris barang hybrid, Kartu Inventaris Ruangan (KIR), mutasi, stiker QR, dan usulan kebutuhan sarpras.',
                'supports_write' => true,
            ],
            [
                'key' => 'canvas',
                'label' => 'Canvas Presentasi',
                'group' => 'Menu Utama',
                'description' => 'Studio & panggung presentasi interaktif berbasis data live SIKAS lintas 5 varian.',
                'supports_write' => false,
            ],

            // Data Master
            [
                'key' => 'sekolah_profile',
                'label' => 'Profil Sekolah & Kop Surat',
                'group' => 'Data Master',
                'description' => 'Identitas sekolah, kepala sekolah, bendahara, dan builder kop surat.',
                'supports_write' => true,
            ],
            [
                'key' => 'kode_kegiatan',
                'label' => 'Kode Kegiatan',
                'group' => 'Data Master',
                'description' => 'Master data kode kegiatan beserta impor/ekspor Excel.',
                'supports_write' => true,
            ],
            [
                'key' => 'rekening_belanja',
                'label' => 'Rekening Belanja',
                'group' => 'Data Master',
                'description' => 'Master data rekening belanja beserta impor/ekspor Excel.',
                'supports_write' => true,
            ],
            [
                'key' => 'data_ptk',
                'label' => 'Data PTK (Guru & Tendik)',
                'group' => 'Data Master',
                'description' => 'Master data Guru & Tenaga Kependidikan per tahun dari ARKAS maupun input manual.',
                'supports_write' => true,
            ],

            // Fitur Pelengkap
            [
                'key' => 'kwitansi',
                'label' => 'Kwitansi',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan, preview, dan cetak kwitansi belanja.',
                'supports_write' => true,
            ],
            [
                'key' => 'tanda_terima',
                'label' => 'Tanda Terima',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan dan cetak bukti tanda terima.',
                'supports_write' => true,
            ],
            [
                'key' => 'bast',
                'label' => 'BAST',
                'group' => 'Fitur Pelengkap',
                'description' => 'Berita Acara Serah Terima barang dan jasa.',
                'supports_write' => true,
            ],
            [
                'key' => 'surat_pesanan',
                'label' => 'Surat Pesanan',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan dan cetak surat pesanan barang/jasa.',
                'supports_write' => true,
            ],
            [
                'key' => 'shp',
                'label' => 'SHP (Surat Hasil Pemeriksaan)',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan Surat Hasil Pemeriksaan barang/jasa hasil pekerjaan dan cetak PDF/Word.',
                'supports_write' => true,
            ],
            [
                'key' => 'bap',
                'label' => 'BAP (Berita Acara Pembayaran)',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan Berita Acara Pembayaran, upload foto dokumentasi pembayaran, dan cetak PDF/Word.',
                'supports_write' => true,
            ],
            [
                'key' => 'spk',
                'label' => 'SPK (Surat Perintah Kerja)',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan Surat Perintah Kerja, pengelolaan rincian pekerjaan & pajak PMK 131/2024, dan cetak PDF/Word.',
                'supports_write' => true,
            ],
            [
                'key' => 'sppd_perjis',
                'label' => 'SPPD & Perjis',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan SPPD, Kwitansi Perjalanan Dinas otomatis, dan cetak PDF/Word.',
                'supports_write' => true,
            ],
            [
                'key' => 'rekening_koran',
                'label' => 'Rekening Koran',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pencatatan mutasi rekening koran, custom template Word, dan arsip PDF/gambar rekening koran.',
                'supports_write' => true,
            ],
            [
                'key' => 'dokumen',
                'label' => 'Dokumen',
                'group' => 'Fitur Pelengkap',
                'description' => 'Arsip dokumen pendukung keuangan sekolah.',
                'supports_write' => true,
            ],
            [
                'key' => 'sk_surat',
                'label' => 'SK & Surat',
                'group' => 'Fitur Pelengkap',
                'description' => 'Folder, template Word/PDF, dan generator SK & surat sekolah.',
                'supports_write' => true,
            ],
            [
                'key' => 'laporan',
                'label' => 'Laporan (SPTJ, SP2B, SPMTH, LPH)',
                'group' => 'Fitur Pelengkap',
                'description' => 'Pembuatan dan cetak laporan pertanggungjawaban.',
                'supports_write' => true,
            ],
            [
                'key' => 'poster_transparansi',
                'label' => 'Poster Transparansi BOSP',
                'group' => 'Fitur Pelengkap',
                'description' => 'Membuat, menyesuaikan tema, mencetak, dan mengekspor poster infografis transparansi BOSP.',
                'supports_write' => false,
            ],
            [
                'key' => 'cetak_spj',
                'label' => 'Cetak SPJ Terpadu',
                'group' => 'Fitur Pelengkap',
                'description' => 'Menyusun bendel SPJ, mendesain cover LPJ modern, melampirkan PDF pendukung, dan mencetak/mengunduh SPJ terpadu.',
                'supports_write' => true,
            ],

            // Integrasi & Sistem
            [
                'key' => 'path_arkas',
                'label' => 'Koneksi & Upload DB ARKAS',
                'group' => 'Integrasi & Sistem',
                'description' => 'Mengatur path lokal atau mengunggah file arkas.db.',
                'supports_write' => true,
            ],
            [
                'key' => 'backup',
                'label' => 'Backup & Restore Database',
                'group' => 'Integrasi & Sistem',
                'description' => 'Backup, restore, reset database, dan manajemen NPSN.',
                'supports_write' => true,
            ],
            [
                'key' => 'network_settings',
                'label' => 'Pengaturan Jaringan',
                'group' => 'Integrasi & Sistem',
                'description' => 'Link LAN sekolah, izin Windows Firewall, dan domain publik.',
                'supports_write' => true,
            ],
            [
                'key' => 'system_update',
                'label' => 'Pembaharuan Aplikasi',
                'group' => 'Integrasi & Sistem',
                'description' => 'Cek rilis terbaru dan jalankan update aplikasi.',
                'supports_write' => true,
            ],
            [
                'key' => 'user_management',
                'label' => 'Management & Role',
                'group' => 'Integrasi & Sistem',
                'description' => 'Kelola akun pengguna, role custom, dan matriks hak akses.',
                'supports_write' => true,
            ],
            [
                'key' => 'activity_logs',
                'label' => 'Log Aktivitas (Audit Trail)',
                'group' => 'Integrasi & Sistem',
                'description' => 'Memantau riwayat aktivitas pengguna, ekspor CSV audit, dan pembersihan log lama.',
                'supports_write' => true,
            ],
        ];
    }

    /**
     * Kemampuan khusus di luar level baca/tulis modul standar.
     *
     * @return array<int, array{key: string, label: string, description: string}>
     */
    public static function abilities(): array
    {
        return [
            [
                'key' => 'rkas_review',
                'label' => 'Telaah Item Belanja RKAS',
                'description' => 'Memberikan catatan telaah/revisi atau menyetujui item belanja RKAS.',
            ],
            [
                'key' => 'rkas_approve',
                'label' => 'Pengesahan / Persetujuan RKAS',
                'description' => 'Mengesahkan atau membatalkan status persetujuan penganggaran RKAS.',
            ],
        ];
    }

    /**
     * Preset izin bawaan untuk role sistem.
     *
     * @return array{modules: array<string, string>, abilities: array<string, bool>}
     */
    public static function defaultPermissionsForRole(string $slug): array
    {
        $modules = [];

        if ($slug === 'kepala_sekolah') {
            $systemHidden = ['path_arkas', 'backup', 'network_settings', 'system_update', 'user_management'];
            foreach (self::modules() as $mod) {
                if ($mod['key'] === 'pbd_arkas') {
                    $modules[$mod['key']] = self::LEVEL_WRITE;
                } else {
                    $modules[$mod['key']] = in_array($mod['key'], $systemHidden, true)
                        ? self::LEVEL_NONE
                        : self::LEVEL_READ;
                }
            }

            return [
                'modules' => $modules,
                'abilities' => [
                    'rkas_review' => true,
                    'rkas_approve' => true,
                ],
            ];
        }

        if ($slug === 'bendahara') {
            foreach (self::modules() as $mod) {
                $modules[$mod['key']] = $mod['supports_write'] ? self::LEVEL_WRITE : self::LEVEL_READ;
            }

            return [
                'modules' => $modules,
                'abilities' => [
                    'rkas_review' => false,
                    'rkas_approve' => false,
                ],
            ];
        }

        // Default aman untuk role baru: hanya Dashboard & Laporan (read)
        foreach (self::modules() as $mod) {
            $modules[$mod['key']] = $mod['key'] === 'dashboard' ? self::LEVEL_READ : self::LEVEL_NONE;
        }

        return [
            'modules' => $modules,
            'abilities' => [
                'rkas_review' => false,
                'rkas_approve' => false,
            ],
        ];
    }

    /**
     * Normalisasi struktur permissions agar selalu konsisten dan aman.
     *
     * @param  array<string, mixed>  $raw
     * @return array{modules: array<string, string>, abilities: array<string, bool>}
     */
    public static function normalizePermissions(array $raw, bool $protectBendaharaAdmin = false): array
    {
        $rawModules = is_array($raw['modules'] ?? null) ? $raw['modules'] : [];
        $rawAbilities = is_array($raw['abilities'] ?? null) ? $raw['abilities'] : [];

        $modules = [];
        foreach (self::modules() as $mod) {
            $key = $mod['key'];
            $val = $rawModules[$key] ?? self::LEVEL_NONE;
            if (! in_array($val, [self::LEVEL_NONE, self::LEVEL_READ, self::LEVEL_WRITE], true)) {
                $val = self::LEVEL_NONE;
            }
            if (! $mod['supports_write'] && $val === self::LEVEL_WRITE) {
                $val = self::LEVEL_READ;
            }
            $modules[$key] = $val;
        }

        if ($protectBendaharaAdmin) {
            $modules['user_management'] = self::LEVEL_WRITE;
        }

        $abilities = [];
        foreach (self::abilities() as $ability) {
            $abilities[$ability['key']] = (bool) ($rawAbilities[$ability['key']] ?? false);
        }

        return [
            'modules' => $modules,
            'abilities' => $abilities,
        ];
    }

    /**
     * Memetakan nama route & HTTP method ke modul + level akses yang diperlukan.
     *
     * @return array{module?: string, level?: string, ability?: string}|null
     */
    public static function resolveRouteRequirement(?string $routeName, string $method, ?string $spjTemplateType = null): ?array
    {
        if (! is_string($routeName) || $routeName === '') {
            return null;
        }

        $normalizedName = self::stripVariantPrefix($routeName);
        $isMutation = in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true);

        if (str_starts_with($normalizedName, 'api.spj-templates.')) {
            if (in_array($spjTemplateType, SpjTemplate::LAPORAN_TYPES, true)) {
                $module = 'laporan';
            } elseif (in_array($spjTemplateType, SpjTemplate::REKAPITULASI_TYPES, true)) {
                $module = 'penatausahaan';
            } elseif (in_array($spjTemplateType, SpjTemplate::SPPD_PERJIS_TYPES, true)) {
                $module = 'sppd_perjis';
            } elseif (in_array($spjTemplateType, SpjTemplate::TYPES, true)) {
                $module = $spjTemplateType;
            } else {
                $module = '__invalid_spj_template_type__';
            }

            return [
                'module' => $module,
                'level' => $isMutation ? self::LEVEL_WRITE : self::LEVEL_READ,
            ];
        }

        // Route akun pribadi & autentikasi selalu diizinkan untuk semua user yang login.
        foreach ([
            'logout',
            'login',
            'password.',
            'profile.',
            'verification.',
            'license.',
            'api.notifications.',
            'api.ai.copilot.',
            'sarpras.label.show',
            'sarpras.label.foto',
        ] as $publicPrefix) {
            if ($normalizedName === rtrim($publicPrefix, '.') || str_starts_with($normalizedName, $publicPrefix)) {
                return null;
            }
        }

        // Route kewenangan khusus RKAS
        if (in_array($normalizedName, ['rkas-review.store', 'rkas-review.destroy'], true)) {
            return ['ability' => 'rkas_review'];
        }
        if ($normalizedName === 'rkas-review.resubmit') {
            return ['module' => 'penganggaran', 'level' => self::LEVEL_WRITE];
        }
        if (in_array($normalizedName, [
            'penganggaran.approve',
            'penganggaran.unapprove',
            'penganggaran.revise',
            'rkas.pergeseran.approve',
            'rkas.pergeseran.revise',
            'rkas-perubahan.pergeseran.approve',
            'rkas-perubahan.pergeseran.revise',
        ], true)) {
            return ['ability' => 'rkas_approve'];
        }
        if ($normalizedName === 'rkas.ai-executive-review') {
            return ['ability' => 'rkas_review_or_penganggaran_write'];
        }

        // Route Path ARKAS khusus (dibedakan dari menu Arkas Tools biasa)
        if (in_array($normalizedName, [
            'arkas-tools.save-path',
            'arkas-tools.set-mode',
            'arkas-tools.upload-db',
            'arkas-tools.upload-init',
            'arkas-tools.upload-chunk',
            'arkas-tools.upload-finalize',
            'arkas-tools.remove-uploaded-db',
            'arkas-tools.agent-pin',
            'arkas-tools.agent-download',
            'arkas-tools.agent-revoke',
            'arkas-tools.helper-download-exe',
            'arkas-tools.helper-download-config',
            'arkas-tools.helper-download-bundle',
            'arkas-tools.helper-generate-token',
            'arkas-tools.helper-reveal-token',
            'arkas-tools.helper-pairing-code',
            'arkas-tools.helper-revoke',
        ], true)) {
            return ['module' => 'path_arkas', 'level' => self::LEVEL_WRITE];
        }
        if ($normalizedName === 'arkas-tools.get-path') {
            return ['module' => 'path_arkas', 'level' => self::LEVEL_READ];
        }

        // Diagnostic & AI helper pada Arkas Tools / BKU
        if (in_array($normalizedName, ['arkas-tools.ai-diagnose', 'arkas-tools.ai-diagnose-context'], true)) {
            return ['module' => 'arkas_tools', 'level' => self::LEVEL_READ];
        }

        // Endpoint preview/resolusi tag SK & Surat bersifat read-only meski memakai POST
        if ($normalizedName === 'sk-surat.data-sources.resolve') {
            return ['module' => 'sk_surat', 'level' => self::LEVEL_READ];
        }

        $prefixMap = [
            'dashboard' => 'dashboard',
            'penganggaran' => 'penganggaran',
            'rkas-perubahan' => 'penganggaran',
            'rkas' => 'penganggaran',
            'penatausahaan' => 'penatausahaan',
            'rekapitulasi.custom.' => 'penatausahaan',
            'api.rekapitulasi.' => 'penatausahaan',
            'bku-audit' => 'penatausahaan',
            'api.bku-audit' => 'penatausahaan',
            'bku' => 'penatausahaan',
            'api.bku' => 'penatausahaan',
            'penerimaan-dana' => 'penatausahaan',
            'penarikan-tunai' => 'penatausahaan',
            'setor-tunai' => 'penatausahaan',
            'bkp-bank' => 'penatausahaan',
            'bkp-pembantu' => 'penatausahaan',
            'bkp-umum' => 'penatausahaan',
            'bkp-pajak' => 'penatausahaan',
            'bkp-rob' => 'penatausahaan',
            'bkp-reg' => 'penatausahaan',
            'ba.' => 'penatausahaan',
            'lpkb.' => 'penatausahaan',
            'realisasi.' => 'penatausahaan',
            'rek-realisasi.' => 'penatausahaan',
            'bhp.' => 'penatausahaan',
            'bhm.' => 'penatausahaan',
            'api.bkp-' => 'penatausahaan',
            'api.ba.' => 'penatausahaan',
            'api.lpkb.' => 'penatausahaan',
            'api.realisasi.' => 'penatausahaan',
            'api.bhp.' => 'penatausahaan',
            'api.bhm.' => 'penatausahaan',
            'sts' => 'sts',
            'api.sts' => 'sts',
            'arkas-tools' => 'arkas_tools',
            'referensi-kode' => 'referensi_kode',
            'pbd-arkas' => 'pbd_arkas',
            'api.pbd-arkas' => 'pbd_arkas',
            'sarpras' => 'sarpras',
            'canvas' => 'canvas',
            'sekolah-profile' => 'sekolah_profile',
            'kode-kegiatan' => 'kode_kegiatan',
            'rekening-belanja' => 'rekening_belanja',
            'data-ptk' => 'data_ptk',
            'kwitansi-perjis' => 'sppd_perjis',
            'api.kwitansi-perjis' => 'sppd_perjis',
            'sppd-perjis' => 'sppd_perjis',
            'api.sppd-perjis' => 'sppd_perjis',
            'sppd' => 'sppd_perjis',
            'api.sppd' => 'sppd_perjis',
            'kwitansi' => 'kwitansi',
            'api.kwitansi' => 'kwitansi',
            'tanda-terima' => 'tanda_terima',
            'api.tanda-terima' => 'tanda_terima',
            'bast' => 'bast',
            'api.bast' => 'bast',
            'surat-pesanan' => 'surat_pesanan',
            'api.surat-pesanan' => 'surat_pesanan',
            'shp' => 'shp',
            'api.shp' => 'shp',
            'bap' => 'bap',
            'api.bap' => 'bap',
            'spk' => 'spk',
            'api.spk' => 'spk',
            'rekening-koran' => 'rekening_koran',
            'api.rekening-koran' => 'rekening_koran',
            'dokumen' => 'dokumen',
            'api.dokumen' => 'dokumen',
            'sk-surat' => 'sk_surat',
            'laporan' => 'laporan',
            'poster-transparansi' => 'poster_transparansi',
            'api.poster-transparansi' => 'poster_transparansi',
            'cetak-spj' => 'cetak_spj',
            'api.cetak-spj' => 'cetak_spj',
            'api.spmth' => 'laporan',
            'api.sptj' => 'laporan',
            'api.sp2b' => 'laporan',
            'api.lph' => 'laporan',
            'integrasi' => 'path_arkas',
            'backup' => 'backup',
            'network-settings' => 'network_settings',
            'system-update' => 'system_update',
            'user-management' => 'user_management',
            'management-role' => 'user_management',
            'activity-logs' => 'activity_logs',
        ];

        if ($normalizedName === 'backup.browse-folders') {
            return [
                'module' => 'backup',
                'level' => self::LEVEL_WRITE,
            ];
        }

        foreach ($prefixMap as $prefix => $module) {
            if ($normalizedName === rtrim($prefix, '.') || str_starts_with($normalizedName, rtrim($prefix, '.').'.') || str_starts_with($normalizedName, $prefix)) {
                return [
                    'module' => $module,
                    'level' => $isMutation ? self::LEVEL_WRITE : self::LEVEL_READ,
                ];
            }
        }

        return null;
    }

    public static function stripVariantPrefix(string $routeName): string
    {
        foreach (VariantConfig::nonRegulerRoutePrefixes() as $prefix) {
            if (Str::startsWith($routeName, $prefix)) {
                return substr($routeName, strlen($prefix));
            }
        }

        return $routeName;
    }
}
