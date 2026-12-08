<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Models\KwitansiPerjis;
use App\Models\RefPtk;
use App\Models\SekolahProfile;
use App\Models\Sppd;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class SppdPerjisController extends Controller
{
    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/SppdPerjis/Index');
    }

    public function getTahunAnggaran()
    {
        try {
            $penganggaranYears = ($this->Penganggaran)::select('id', 'tahun_anggaran')
                ->orderBy('tahun_anggaran', 'desc')
                ->get()
                ->map(fn ($p) => [
                    'id' => (int) $p->tahun_anggaran,
                    'penganggaran_id' => (int) $p->id,
                    'tahun_anggaran' => (string) $p->tahun_anggaran,
                ]);

            $existingYears = Sppd::query()
                ->forVariant($this->variant)
                ->select('tahun_anggaran')
                ->distinct()
                ->pluck('tahun_anggaran')
                ->merge(
                    KwitansiPerjis::query()
                        ->forVariant($this->variant)
                        ->select('tahun_anggaran')
                        ->distinct()
                        ->pluck('tahun_anggaran')
                )
                ->map(fn ($y) => (int) $y)
                ->unique();

            $knownYears = $penganggaranYears->pluck('id')->all();
            foreach ($existingYears as $y) {
                if ($y >= 2000 && ! in_array($y, $knownYears, true)) {
                    $penganggaranYears->push([
                        'id' => $y,
                        'penganggaran_id' => null,
                        'tahun_anggaran' => (string) $y,
                    ]);
                }
            }

            $sorted = $penganggaranYears->sortByDesc('id')->values();

            return response()->json([
                'success' => true,
                'data' => $sorted,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error getting tahun anggaran SPPD & Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tahun anggaran.',
            ], 500);
        }
    }

    public function getBkuOptions(Request $request)
    {
        try {
            $tahun = $request->input('tahun');
            $search = trim((string) $request->input('search', ''));

            $query = ($this->BukuKasUmum)::with(['penganggaran', 'kodeKegiatan', 'rekeningBelanja'])
                ->where(function ($q) {
                    $q->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                });

            if ($tahun !== null && $tahun !== '' && is_numeric($tahun)) {
                $tahunInt = (int) $tahun;
                $penganggaranIds = ($this->Penganggaran)::where('tahun_anggaran', $tahunInt)->pluck('id');
                if ($penganggaranIds->isNotEmpty()) {
                    $query->whereIn(VariantConfig::penganggaranFk($this->variant), $penganggaranIds);
                } else {
                    return response()->json(['success' => true, 'data' => []]);
                }
            }

            if ($search !== '') {
                $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
                $query->where(function ($q) use ($search, $likeOp) {
                    $q->where('uraian', $likeOp, "%{$search}%")
                        ->orWhere('uraian_opsional', $likeOp, "%{$search}%")
                        ->orWhere('id_transaksi', $likeOp, "%{$search}%");
                });
            }

            $rows = $query->orderByDesc('tanggal_transaksi')->orderByDesc('id')->limit(100)->get();

            $formatted = $rows->map(function ($bku) {
                $tanggalYmd = $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi)->format('Y-m-d') : '';
                $tanggalDisplay = $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi)->format('d/m/Y') : '-';
                $uraian = $bku->uraian_opsional ?: ($bku->uraian ?: '-');

                return [
                    'id' => (int) $bku->id,
                    'penganggaran_id' => (int) $bku->{VariantConfig::penganggaranFk($this->variant)},
                    'tahun_anggaran' => (int) ($bku->penganggaran?->tahun_anggaran ?? date('Y')),
                    'no_bukti' => (string) ($bku->id_transaksi ?? ''),
                    'kode_sub_kegiatan' => (string) ($bku->kodeKegiatan?->kode ?? ''),
                    'nama_kegiatan' => (string) ($bku->kodeKegiatan?->uraian ?? ''),
                    'kode_rekening' => (string) ($bku->rekeningBelanja?->kode_rekening ?? ''),
                    'rincian_objek' => (string) ($bku->rekeningBelanja?->rincian_objek ?? ''),
                    'uraian' => $uraian,
                    'tanggal' => $tanggalYmd,
                    'tanggal_display' => $tanggalDisplay,
                    'nominal' => (float) ($bku->total_transaksi_kotor ?? 0),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error getting BKU options SPPD & Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar transaksi BKU.',
            ], 500);
        }
    }

    public function getPtkOptions(Request $request)
    {
        try {
            $tahun = $request->input('tahun');
            $search = trim((string) $request->input('search', ''));

            $query = RefPtk::query()->where('is_active', true);

            if ($tahun !== null && $tahun !== '' && is_numeric($tahun)) {
                $query->forYear((int) $tahun);
            }

            if ($search !== '') {
                $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
                $query->where(function ($q) use ($search, $likeOp) {
                    $q->where('nama', $likeOp, "%{$search}%")
                        ->orWhere('nuptk', $likeOp, "%{$search}%");
                });
            }

            $ptks = $query->orderBy('nama')->limit(100)->get()->map(fn (RefPtk $ptk) => [
                'id' => (int) $ptk->id,
                'tahun' => (int) $ptk->tahun,
                'nama' => (string) $ptk->nama,
                'nip_nuptk' => (string) ($ptk->nuptk ?? ''),
                'jabatan' => $ptk->jenis_label,
                'jenis_ptk_arkas' => (int) $ptk->jenis_ptk_arkas,
            ]);

            return response()->json([
                'success' => true,
                'data' => $ptks,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error getting PTK options SPPD & Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data PTK.',
            ], 500);
        }
    }

    public function getDefaults(Request $request)
    {
        try {
            $tahunParam = $request->input('tahun');
            $sekolah = SekolahProfile::first();

            $penganggaranQuery = ($this->Penganggaran)::query();
            if ($tahunParam !== null && $tahunParam !== '' && is_numeric($tahunParam)) {
                $penganggaran = (clone $penganggaranQuery)->where('tahun_anggaran', (int) $tahunParam)->first()
                    ?? ($this->Penganggaran)::orderByDesc('tahun_anggaran')->first();
            } else {
                $penganggaran = ($this->Penganggaran)::orderByDesc('tahun_anggaran')->first();
            }

            $tahun = $penganggaran?->tahun_anggaran ? (int) $penganggaran->tahun_anggaran : (int) date('Y');
            $kota = trim((string) ($sekolah?->kabupaten_kota ?: $sekolah?->kecamatan ?: ''));
            $namaSekolah = trim((string) ($sekolah?->nama_sekolah ?? ''));
            $sumberDana = VariantConfig::title($this->variant);

            return response()->json([
                'success' => true,
                'data' => [
                    'tahun_anggaran' => $tahun,
                    'penganggaran_id' => $penganggaran?->id ? (int) $penganggaran->id : null,
                    'sumber_dana' => $sumberDana,
                    'nama_sekolah' => $namaSekolah,
                    'tempat_berangkat' => $kota,
                    'dikeluarkan_di' => $kota,
                    'instansi_pembebanan' => $namaSekolah,
                    'ppk_jabatan' => 'Pejabat Pembuat Komitmen (PPK)',
                    'ppk_nama' => (string) ($penganggaran?->kepala_sekolah ?? ''),
                    'ppk_nip' => (string) ($penganggaran?->nip_kepala_sekolah ?? ''),
                    'visum_berangkat_jabatan' => 'Kepala / Atasan Langsung',
                    'visum_berangkat_nama' => (string) ($penganggaran?->kepala_sekolah ?? ''),
                    'visum_berangkat_nip' => (string) ($penganggaran?->nip_kepala_sekolah ?? ''),
                    'perhatian_visum' => Sppd::DEFAULT_PERHATIAN_VISUM,
                    'kpa_jabatan' => 'Kuasa Pengguna Anggaran',
                    'kpa_nama' => (string) ($penganggaran?->kepala_sekolah ?? ''),
                    'kpa_nip' => (string) ($penganggaran?->nip_kepala_sekolah ?? ''),
                    'bendahara_jabatan' => 'Bendahara Pengeluaran Pembantu',
                    'bendahara_nama' => (string) ($penganggaran?->bendahara ?? ''),
                    'bendahara_nip' => (string) ($penganggaran?->nip_bendahara ?? ''),
                    'penerima_jabatan' => 'Peserta Perjalanan Dinas',
                    'terima_dari' => $namaSekolah !== ''
                        ? "Bendahara {$sumberDana} {$namaSekolah}"
                        : "Bendahara {$sumberDana}",
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Error getting defaults SPPD & Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat nilai default.',
            ], 500);
        }
    }

    protected function renderVariant(string $component, array $props = [])
    {
        $var = $this->variant ?? (request()->route() ? (request()->route()->parameter('variant') ?? request()->get('_variant', 'reguler')) : 'reguler');
        if (app()->bound('variant')) {
            $var = app('variant');
        }

        return Inertia::render(VariantConfig::pagePrefix($var).$component, array_merge($props, [
            'variant' => $var,
            'routePrefix' => VariantConfig::routePrefix($var),
        ]));
    }
}
