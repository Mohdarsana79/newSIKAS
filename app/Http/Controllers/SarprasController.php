<?php

namespace App\Http\Controllers;

use App\Config\PermissionCatalog;
use App\Models\PbdPlan;
use App\Models\RefBarang;
use App\Models\RefPtk;
use App\Models\SarprasBarang;
use App\Models\SarprasKebutuhan;
use App\Models\SarprasMutasi;
use App\Models\SarprasRuangan;
use App\Models\SekolahProfile;
use App\Services\Sarpras\SarprasBkuImportService;
use App\Services\Sarpras\SarprasDapodikImportService;
use App\Services\Sarpras\SarprasKebutuhanService;
use App\Services\Sarpras\SarprasMutasiService;
use App\Services\Sarpras\SarprasQrCodeService;
use App\Services\Sarpras\SarprasRegisterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SarprasController extends Controller
{
    public function __construct(
        protected SarprasRegisterService $registerService,
        protected SarprasDapodikImportService $dapodikService,
        protected SarprasBkuImportService $bkuService,
        protected SarprasMutasiService $mutasiService,
        protected SarprasKebutuhanService $kebutuhanService,
        protected SarprasQrCodeService $qrService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $canWrite = $user?->canAccessModule('sarpras', PermissionCatalog::LEVEL_WRITE) ?? false;
        $canPushPbd = $canWrite && ($user?->canAccessModule('pbd_arkas', PermissionCatalog::LEVEL_WRITE) ?? false);

        $ruangans = SarprasRuangan::query()
            ->with('penanggungJawabPtk:id,nama,nuptk,jenis_ptk_arkas')
            ->withCount(['activeBarangs as jumlah_item'])
            ->withSum('activeBarangs as total_unit', 'jumlah_total')
            ->withSum('activeBarangs as total_nilai', 'total_harga')
            ->orderBy('nama_ruangan')
            ->get();

        $barangs = SarprasBarang::query()
            ->with('ruangan:id,kode_ruangan,nama_ruangan')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $mutasis = SarprasMutasi::query()
            ->with([
                'barang:id,kode_barang,nama_barang,register_awal,register_akhir',
                'dariRuangan:id,kode_ruangan,nama_ruangan',
                'keRuangan:id,kode_ruangan,nama_ruangan',
                'creator:id,name',
            ])
            ->orderByDesc('tanggal_mutasi')
            ->orderByDesc('id')
            ->limit(250)
            ->get();

        $kebutuhans = SarprasKebutuhan::query()
            ->with([
                'ruangan:id,kode_ruangan,nama_ruangan',
                'barangReferensi:id,kode_barang,nama_barang,jumlah_rusak_berat',
                'pbdPlan:id,tahun_perencanaan,status',
            ])
            ->orderByDesc('tahun_rencana')
            ->orderByRaw("CASE prioritas WHEN 'tinggi' THEN 1 WHEN 'sedang' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->get();

        $activeBarangs = $barangs->where('status_aset', '!=', SarprasBarang::STATUS_DIHAPUSKAN);
        $totalUnit = (int) $activeBarangs->sum('jumlah_total');
        $totalBaik = (int) $activeBarangs->sum('jumlah_baik');
        $totalRr = (int) $activeBarangs->sum('jumlah_rusak_ringan');
        $totalRb = (int) $activeBarangs->sum('jumlah_rusak_berat');
        $totalNilai = (float) $activeBarangs->sum('total_harga');

        $kibChart = [];
        foreach (SarprasBarang::KATEGORI_KIB as $kibKey => $kibLabel) {
            $subset = $activeBarangs->where('kategori_kib', $kibKey);
            $kibChart[] = [
                'key' => $kibKey,
                'label' => $kibLabel,
                'short_label' => match ($kibKey) {
                    'kib_a' => 'KIB A',
                    'kib_b' => 'KIB B',
                    'kib_c' => 'KIB C',
                    'kib_d' => 'KIB D',
                    'kib_e' => 'KIB E',
                    default => 'Ekstra',
                },
                'baik' => (int) $subset->sum('jumlah_baik'),
                'rusak_ringan' => (int) $subset->sum('jumlah_rusak_ringan'),
                'rusak_berat' => (int) $subset->sum('jumlah_rusak_berat'),
                'nilai' => (float) $subset->sum('total_harga'),
            ];
        }

        $damagedAlerts = $activeBarangs
            ->where('jumlah_rusak_berat', '>', 0)
            ->take(8)
            ->values()
            ->map(static fn (SarprasBarang $b) => [
                'id' => $b->id,
                'kode_barang' => $b->kode_barang,
                'nama_barang' => $b->nama_barang,
                'ruangan_nama' => $b->ruangan?->nama_ruangan ?? 'Gudang Umum',
                'jumlah_rusak_berat' => $b->jumlah_rusak_berat,
                'kategori_kib' => $b->kategori_kib,
                'harga_satuan' => $b->harga_satuan,
            ]);

        $latestPtkYear = RefPtk::query()->max('tahun');
        $ptkOptions = $latestPtkYear
            ? RefPtk::query()
                ->where('tahun', $latestPtkYear)
                ->where('is_active', true)
                ->orderBy('nama')
                ->get(['id', 'nama', 'nuptk', 'jenis_ptk_arkas'])
            : collect();

        $pbdPlans = PbdPlan::query()
            ->with('rkjpItems:id,pbd_plan_id,kegiatan_benahi')
            ->where('status', PbdPlan::STATUS_DRAFT)
            ->orderByDesc('tahun_perencanaan')
            ->get(['id', 'tahun_perencanaan', 'nama_satuan', 'status']);

        $sekolah = SekolahProfile::first([
            'nama_sekolah',
            'npsn',
            'pengurus_barang_ptk_id',
            'pengurus_barang_nama',
            'pengurus_barang_nip',
            'pengurus_barang_jenis_id',
            'pengurus_barang_jabatan',
            'pengurus_barang_sk',
        ]);

        return Inertia::render('Sarpras/Index', [
            'summary' => [
                'total_ruangan' => $ruangans->where('is_active', true)->count(),
                'total_item' => $activeBarangs->count(),
                'total_unit' => $totalUnit,
                'total_baik' => $totalBaik,
                'total_rusak_ringan' => $totalRr,
                'total_rusak_berat' => $totalRb,
                'total_nilai' => $totalNilai,
                'total_usulan' => $kebutuhans->whereNotIn('status', [SarprasKebutuhan::STATUS_DITOLAK, SarprasKebutuhan::STATUS_TEREALISASI])->count(),
                'total_estimasi_usulan' => (float) $kebutuhans->whereNotIn('status', [SarprasKebutuhan::STATUS_DITOLAK, SarprasKebutuhan::STATUS_TEREALISASI])->sum('estimasi_total'),
                'kib_chart' => $kibChart,
                'damaged_alerts' => $damagedAlerts,
            ],
            'ruangans' => $ruangans,
            'barangs' => $barangs,
            'mutasis' => $mutasis,
            'kebutuhans' => $kebutuhans,
            'ptkOptions' => $ptkOptions,
            'pbdPlans' => $pbdPlans,
            'sekolah' => $sekolah,
            'meta' => [
                'jenis_ruangan' => SarprasRuangan::JENIS_RUANGAN,
                'kondisi_ruangan' => SarprasRuangan::KONDISI,
                'kategori_kib' => SarprasBarang::KATEGORI_KIB,
                'asal_perolehan' => SarprasBarang::ASAL_PEROLEHAN,
                'jenis_mutasi' => SarprasMutasi::JENIS_LABELS,
                'jenis_kebutuhan' => SarprasKebutuhan::JENIS_LABELS,
                'prioritas_kebutuhan' => SarprasKebutuhan::PRIORITAS_LABELS,
                'status_kebutuhan' => SarprasKebutuhan::STATUS_LABELS,
                'default_tahun_rencana' => (int) now()->year + 1,
            ],
            'canWrite' => $canWrite,
            'canPushPbd' => $canPushPbd,
        ]);
    }

    // ─── Pengurus Barang Sekolah ───────────────────────────────────

    public function updatePengurusBarang(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'pengurus_barang_ptk_id' => 'nullable|integer|exists:ref_ptks,id',
            'pengurus_barang_nama' => 'nullable|string|max:160',
            'pengurus_barang_nip' => 'nullable|string|max:50',
            'pengurus_barang_jenis_id' => ['nullable', Rule::in(['NIP', 'NUPTK'])],
            'pengurus_barang_jabatan' => 'nullable|string|max:120',
            'pengurus_barang_sk' => 'nullable|string|max:120',
        ]);

        $sekolah = SekolahProfile::first();
        if (! $sekolah) {
            return response()->json([
                'success' => false,
                'message' => 'Profil sekolah belum tersedia. Lengkapi Profil Sekolah terlebih dahulu.',
            ], 422);
        }

        if (! empty($validated['pengurus_barang_ptk_id']) && empty($validated['pengurus_barang_nama'])) {
            $ptk = RefPtk::find($validated['pengurus_barang_ptk_id']);
            if ($ptk) {
                $validated['pengurus_barang_nama'] = $ptk->nama;
            }
        }

        if (! empty($validated['pengurus_barang_nip']) && empty($validated['pengurus_barang_jenis_id'])) {
            $validated['pengurus_barang_jenis_id'] = 'NIP';
        }

        $sekolah->update([
            'pengurus_barang_ptk_id' => $validated['pengurus_barang_ptk_id'] ?? null,
            'pengurus_barang_nama' => $validated['pengurus_barang_nama'] ?? null,
            'pengurus_barang_nip' => $validated['pengurus_barang_nip'] ?? null,
            'pengurus_barang_jenis_id' => $validated['pengurus_barang_jenis_id'] ?? null,
            'pengurus_barang_jabatan' => $validated['pengurus_barang_jabatan'] ?? null,
            'pengurus_barang_sk' => $validated['pengurus_barang_sk'] ?? null,
        ]);

        return $this->respond($request, 'Data Pengurus Barang berhasil disimpan.', [
            'pengurus_barang' => $sekolah->only([
                'pengurus_barang_ptk_id',
                'pengurus_barang_nama',
                'pengurus_barang_nip',
                'pengurus_barang_jenis_id',
                'pengurus_barang_jabatan',
                'pengurus_barang_sk',
            ]),
        ]);
    }

    // ─── Master Ruangan ────────────────────────────────────────────

    public function storeRuangan(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'kode_ruangan' => 'nullable|string|max:40|unique:sarpras_ruangans,kode_ruangan',
            'nama_ruangan' => 'required|string|max:160',
            'jenis_ruangan' => ['required', Rule::in(array_keys(SarprasRuangan::JENIS_RUANGAN))],
            'gedung' => 'nullable|string|max:80',
            'lantai' => 'nullable|string|max:20',
            'panjang_m' => 'nullable|numeric|min:0|max:9999',
            'lebar_m' => 'nullable|numeric|min:0|max:9999',
            'kondisi_ruangan' => ['required', Rule::in(array_keys(SarprasRuangan::KONDISI))],
            'penanggung_jawab_ptk_id' => 'nullable|integer|exists:ref_ptks,id',
            'penanggung_jawab_nama' => 'nullable|string|max:160',
            'penanggung_jawab_nip' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:2000',
        ]);

        if (empty($validated['kode_ruangan'])) {
            $validated['kode_ruangan'] = $this->registerService->generateRuanganCode(
                $validated['nama_ruangan'],
                $validated['jenis_ruangan']
            );
        }

        if (! empty($validated['penanggung_jawab_ptk_id']) && empty($validated['penanggung_jawab_nama'])) {
            $ptk = RefPtk::find($validated['penanggung_jawab_ptk_id']);
            if ($ptk) {
                $validated['penanggung_jawab_nama'] = $ptk->nama;
            }
        }

        $validated['is_active'] = $validated['is_active'] ?? true;
        $validated['created_by'] = $request->user()?->id;
        $validated['updated_by'] = $request->user()?->id;

        $ruangan = SarprasRuangan::create($validated);

        return $this->respond($request, 'Ruangan berhasil ditambahkan.', ['ruangan' => $ruangan], 201);
    }

    public function updateRuangan(Request $request, SarprasRuangan $ruangan): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'kode_ruangan' => ['required', 'string', 'max:40', Rule::unique('sarpras_ruangans', 'kode_ruangan')->ignore($ruangan->id)],
            'nama_ruangan' => 'required|string|max:160',
            'jenis_ruangan' => ['required', Rule::in(array_keys(SarprasRuangan::JENIS_RUANGAN))],
            'gedung' => 'nullable|string|max:80',
            'lantai' => 'nullable|string|max:20',
            'panjang_m' => 'nullable|numeric|min:0|max:9999',
            'lebar_m' => 'nullable|numeric|min:0|max:9999',
            'kondisi_ruangan' => ['required', Rule::in(array_keys(SarprasRuangan::KONDISI))],
            'penanggung_jawab_ptk_id' => 'nullable|integer|exists:ref_ptks,id',
            'penanggung_jawab_nama' => 'nullable|string|max:160',
            'penanggung_jawab_nip' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:2000',
        ]);

        if (! empty($validated['penanggung_jawab_ptk_id'])) {
            $ptk = RefPtk::find($validated['penanggung_jawab_ptk_id']);
            if ($ptk && empty($validated['penanggung_jawab_nama'])) {
                $validated['penanggung_jawab_nama'] = $ptk->nama;
            }
        }

        $validated['luas_m2'] = (isset($validated['panjang_m'], $validated['lebar_m']) && $validated['panjang_m'] !== null && $validated['lebar_m'] !== null)
            ? round((float) $validated['panjang_m'] * (float) $validated['lebar_m'], 2)
            : null;
        $validated['updated_by'] = $request->user()?->id;

        $ruangan->update($validated);

        return $this->respond($request, 'Data ruangan berhasil diperbarui.', ['ruangan' => $ruangan->fresh()]);
    }

    public function destroyRuangan(Request $request, SarprasRuangan $ruangan): JsonResponse|RedirectResponse
    {
        $hasActiveItems = $ruangan->activeBarangs()->exists();
        if ($hasActiveItems) {
            return response()->json([
                'success' => false,
                'message' => 'Ruangan masih berisi barang inventaris aktif. Pindahkan barang terlebih dahulu sebelum menghapus ruangan.',
            ], 422);
        }

        $ruangan->delete();

        return $this->respond($request, 'Ruangan berhasil dihapus.');
    }

    // ─── Inventaris Barang ─────────────────────────────────────────

    public function storeBarang(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'ruangan_id' => 'nullable|integer|exists:sarpras_ruangans,id',
            'kode_barang' => 'nullable|string|max:60',
            'kategori_kib' => ['required', Rule::in(array_keys(SarprasBarang::KATEGORI_KIB))],
            'tracking_mode' => ['required', Rule::in([SarprasBarang::TRACKING_BATCH, SarprasBarang::TRACKING_UNIT])],
            'nama_barang' => 'required|string|max:255',
            'merk_model' => 'nullable|string|max:160',
            'no_seri_pabrik' => 'nullable|string|max:120',
            'ukuran' => 'nullable|string|max:100',
            'bahan' => 'nullable|string|max:100',
            'tahun_perolehan' => 'required|integer|min:1980|max:2099',
            'asal_perolehan' => ['required', Rule::in(array_keys(SarprasBarang::ASAL_PEROLEHAN))],
            'harga_satuan' => 'required|numeric|min:0',
            'jumlah_baik' => 'required|integer|min:0',
            'jumlah_rusak_ringan' => 'required|integer|min:0',
            'jumlah_rusak_berat' => 'required|integer|min:0',
            'no_bukti_perolehan' => 'nullable|string|max:120',
            'keterangan' => 'nullable|string|max:2000',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $sum = (int) $validated['jumlah_baik'] + (int) $validated['jumlah_rusak_ringan'] + (int) $validated['jumlah_rusak_berat'];
        if ($sum < 1) {
            return response()->json(['success' => false, 'message' => 'Total jumlah barang (Baik + RR + RB) minimal 1 unit.'], 422);
        }
        if ($validated['tracking_mode'] === SarprasBarang::TRACKING_UNIT && $sum !== 1) {
            return response()->json(['success' => false, 'message' => 'Mode Per-Unit wajib memiliki tepat 1 unit barang.'], 422);
        }

        $fotoPath = $request->hasFile('foto')
            ? $request->file('foto')->store('sarpras/barang', 'public')
            : null;

        $userId = $request->user()?->id;

        $barang = DB::transaction(function () use ($validated, $sum, $fotoPath, $userId): SarprasBarang {
            $kodeBarang = trim((string) ($validated['kode_barang'] ?? '')) ?: $this->registerService->generateKodeBarang($validated['kategori_kib']);
            [$regAwal, $regAkhir] = $this->registerService->allocateRegisterRange($kodeBarang, (int) $validated['tahun_perolehan'], $sum);

            $created = SarprasBarang::create([
                'ruangan_id' => $validated['ruangan_id'] ?? null,
                'kode_barang' => $kodeBarang,
                'kategori_kib' => $validated['kategori_kib'],
                'tracking_mode' => $validated['tracking_mode'],
                'register_awal' => $regAwal,
                'register_akhir' => $regAkhir,
                'nama_barang' => $validated['nama_barang'],
                'merk_model' => $validated['merk_model'] ?? null,
                'no_seri_pabrik' => $validated['no_seri_pabrik'] ?? null,
                'ukuran' => $validated['ukuran'] ?? null,
                'bahan' => $validated['bahan'] ?? null,
                'tahun_perolehan' => (int) $validated['tahun_perolehan'],
                'asal_perolehan' => $validated['asal_perolehan'],
                'harga_satuan' => (float) $validated['harga_satuan'],
                'jumlah_total' => $sum,
                'jumlah_baik' => (int) $validated['jumlah_baik'],
                'jumlah_rusak_ringan' => (int) $validated['jumlah_rusak_ringan'],
                'jumlah_rusak_berat' => (int) $validated['jumlah_rusak_berat'],
                'status_aset' => SarprasBarang::STATUS_AKTIF,
                'foto_path' => $fotoPath,
                'source_type' => 'manual',
                'no_bukti_perolehan' => $validated['no_bukti_perolehan'] ?? null,
                'keterangan' => $validated['keterangan'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            SarprasMutasi::create([
                'barang_id' => $created->id,
                'jenis_mutasi' => SarprasMutasi::JENIS_PEROLEHAN,
                'tanggal_mutasi' => now()->toDateString(),
                'ke_ruangan_id' => $created->ruangan_id,
                'jumlah_diproses' => $sum,
                'kondisi_sesudah' => $created->kondisiSummary(),
                'no_dokumen' => $created->no_bukti_perolehan,
                'catatan' => 'Input manual inventaris barang',
                'created_by' => $userId,
            ]);

            return $created;
        });

        return $this->respond($request, 'Barang inventaris berhasil ditambahkan.', ['barang' => $barang->load('ruangan')], 201);
    }

    public function updateBarang(Request $request, SarprasBarang $barang): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'kode_barang' => 'required|string|max:60',
            'kategori_kib' => ['required', Rule::in(array_keys(SarprasBarang::KATEGORI_KIB))],
            'nama_barang' => 'required|string|max:255',
            'merk_model' => 'nullable|string|max:160',
            'no_seri_pabrik' => 'nullable|string|max:120',
            'ukuran' => 'nullable|string|max:100',
            'bahan' => 'nullable|string|max:100',
            'tahun_perolehan' => 'required|integer|min:1980|max:2099',
            'asal_perolehan' => ['required', Rule::in(array_keys(SarprasBarang::ASAL_PEROLEHAN))],
            'harga_satuan' => 'required|numeric|min:0',
            'no_bukti_perolehan' => 'nullable|string|max:120',
            'keterangan' => 'nullable|string|max:2000',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        if ($request->hasFile('foto')) {
            if ($barang->foto_path && Storage::disk('public')->exists($barang->foto_path)) {
                Storage::disk('public')->delete($barang->foto_path);
            }
            $validated['foto_path'] = $request->file('foto')->store('sarpras/barang', 'public');
        }
        unset($validated['foto']);

        $validated['updated_by'] = $request->user()?->id;
        $barang->update($validated);

        return $this->respond($request, 'Data barang berhasil diperbarui.', ['barang' => $barang->fresh('ruangan')]);
    }

    public function destroyBarang(Request $request, SarprasBarang $barang): JsonResponse|RedirectResponse
    {
        if ($barang->foto_path && Storage::disk('public')->exists($barang->foto_path)) {
            Storage::disk('public')->delete($barang->foto_path);
        }
        $barang->delete();

        return $this->respond($request, 'Data barang berhasil dihapus.');
    }

    // ─── Mutasi & Kondisi ──────────────────────────────────────────

    public function storeMutasi(Request $request, SarprasBarang $barang): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'jenis_mutasi' => ['required', Rule::in([
                SarprasMutasi::JENIS_PINDAH_RUANGAN,
                SarprasMutasi::JENIS_UBAH_KONDISI,
                SarprasMutasi::JENIS_PERBAIKAN,
                SarprasMutasi::JENIS_PENGHAPUSAN,
                SarprasMutasi::JENIS_PEMULIHAN,
            ])],
            'tanggal_mutasi' => 'nullable|date',
            'ke_ruangan_id' => 'nullable|integer|exists:sarpras_ruangans,id',
            'jumlah_diproses' => 'nullable|integer|min:1',
            'move_baik' => 'nullable|integer|min:0',
            'move_rusak_ringan' => 'nullable|integer|min:0',
            'move_rusak_berat' => 'nullable|integer|min:0',
            'jumlah_baik' => 'nullable|integer|min:0',
            'jumlah_rusak_ringan' => 'nullable|integer|min:0',
            'jumlah_rusak_berat' => 'nullable|integer|min:0',
            'from_rusak_ringan' => 'nullable|integer|min:0',
            'from_rusak_berat' => 'nullable|integer|min:0',
            'biaya_perbaikan' => 'nullable|numeric|min:0',
            'status_aset' => ['nullable', Rule::in([SarprasBarang::STATUS_DIUSULKAN_HAPUS, SarprasBarang::STATUS_DIHAPUSKAN])],
            'no_dokumen' => 'nullable|string|max:120',
            'catatan' => 'nullable|string|max:2000',
        ]);

        $userId = $request->user()?->id;

        $mutasi = match ($validated['jenis_mutasi']) {
            SarprasMutasi::JENIS_PINDAH_RUANGAN => $this->mutasiService->pindahRuangan($barang, $validated, $userId),
            SarprasMutasi::JENIS_UBAH_KONDISI => $this->mutasiService->ubahKondisi($barang, $validated, $userId),
            SarprasMutasi::JENIS_PERBAIKAN => $this->mutasiService->perbaikan($barang, $validated, $userId),
            SarprasMutasi::JENIS_PENGHAPUSAN => $this->mutasiService->penghapusan($barang, $validated, $userId),
            SarprasMutasi::JENIS_PEMULIHAN => $this->mutasiService->pemulihan($barang, $validated, $userId),
        };

        return $this->respond($request, 'Mutasi aset berhasil dicatat.', ['mutasi' => $mutasi], 201);
    }

    public function indexMutasi(Request $request): JsonResponse
    {
        $query = SarprasMutasi::query()->with([
            'barang:id,kode_barang,nama_barang,register_awal,register_akhir',
            'dariRuangan:id,kode_ruangan,nama_ruangan',
            'keRuangan:id,kode_ruangan,nama_ruangan',
            'creator:id,name',
        ]);

        if ($request->filled('jenis_mutasi')) {
            $query->where('jenis_mutasi', (string) $request->query('jenis_mutasi'));
        }
        if ($request->filled('barang_id')) {
            $query->where('barang_id', (int) $request->query('barang_id'));
        }

        return response()->json([
            'success' => true,
            'items' => $query->orderByDesc('tanggal_mutasi')->orderByDesc('id')->limit(300)->get(),
        ]);
    }

    // ─── Impor Dapodik & Tarik BKU ─────────────────────────────────

    public function previewDapodik(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:15360',
        ]);

        try {
            $preview = $this->dapodikService->preview($request->file('file')->getRealPath());

            return response()->json(['success' => true, 'data' => $preview]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function commitDapodik(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ruangans' => 'nullable|array',
            'barangs' => 'nullable|array',
        ]);

        $stats = $this->dapodikService->commit($validated, $request->user()?->id);

        return response()->json([
            'success' => true,
            'message' => "Impor Dapodik selesai: {$stats['ruangan_created']} ruangan baru, {$stats['ruangan_updated']} diperbarui, {$stats['barang_created']} barang baru, {$stats['barang_updated']} diperbarui.",
            'stats' => $stats,
        ]);
    }

    public function bkuCandidates(Request $request): JsonResponse
    {
        $candidates = $this->bkuService->listCandidates([
            'variant' => $request->query('variant'),
            'tahun' => $request->query('tahun'),
            'include_ekstrakomptabel' => $request->query('include_ekstrakomptabel'),
            'search' => $request->query('search'),
        ]);

        return response()->json([
            'success' => true,
            'items' => $candidates,
        ]);
    }

    public function commitBku(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.source_variant' => 'required|string',
            'items.*.source_bku_detail_id' => 'required|integer|min:1',
            'items.*.qty_impor' => 'required|integer|min:1',
            'items.*.tracking_mode' => ['nullable', Rule::in([SarprasBarang::TRACKING_BATCH, SarprasBarang::TRACKING_UNIT])],
            'items.*.ruangan_id' => 'nullable|integer|exists:sarpras_ruangans,id',
            'items.*.kategori_kib' => ['nullable', Rule::in(array_keys(SarprasBarang::KATEGORI_KIB))],
            'items.*.nama_barang' => 'nullable|string|max:255',
            'items.*.merk_model' => 'nullable|string|max:160',
            'items.*.bahan' => 'nullable|string|max:100',
            'items.*.ukuran' => 'nullable|string|max:100',
        ]);

        $stats = $this->bkuService->commit($validated['items'], $request->user()?->id);

        return response()->json([
            'success' => true,
            'message' => "Berhasil menarik {$stats['total_unit']} unit ({$stats['created_count']} baris inventaris) dari BKU.",
            'stats' => $stats,
        ]);
    }

    // ─── Usulan Kebutuhan & Push PBD ARKAS ─────────────────────────

    public function kebutuhanSuggestions(Request $request): JsonResponse
    {
        $tahun = (int) ($request->query('tahun_rencana') ?: (now()->year + 1));

        return response()->json([
            'success' => true,
            'tahun_rencana' => $tahun,
            'items' => $this->kebutuhanService->buildSuggestions($tahun),
        ]);
    }

    public function storeKebutuhan(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'tahun_rencana' => 'required|integer|min:2020|max:2099',
            'ruangan_id' => 'nullable|integer|exists:sarpras_ruangans,id',
            'barang_referensi_id' => 'nullable|integer|exists:sarpras_barangs,id',
            'jenis_kebutuhan' => ['required', Rule::in(array_keys(SarprasKebutuhan::JENIS_LABELS))],
            'kategori_kib' => ['required', Rule::in(array_keys(SarprasBarang::KATEGORI_KIB))],
            'nama_kebutuhan' => 'required|string|max:255',
            'spesifikasi' => 'nullable|string|max:2000',
            'volume' => 'required|numeric|gt:0',
            'satuan' => 'required|string|max:50',
            'estimasi_harga_satuan' => 'required|numeric|min:0',
            'id_barang_ssh' => 'nullable|string|max:80',
            'kode_rekening_ref' => 'nullable|string|max:60',
            'sumber_dana_rencana' => 'required|string|max:50',
            'prioritas' => ['required', Rule::in(array_keys(SarprasKebutuhan::PRIORITAS_LABELS))],
            'alasan_kebutuhan' => 'nullable|string|max:2000',
            'foto_kondisi' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        if ($request->hasFile('foto_kondisi')) {
            $validated['foto_kondisi_path'] = $request->file('foto_kondisi')->store('sarpras/kebutuhan', 'public');
        }
        unset($validated['foto_kondisi']);

        $validated['status'] = SarprasKebutuhan::STATUS_USULAN;
        $validated['created_by'] = $request->user()?->id;
        $validated['updated_by'] = $request->user()?->id;

        $item = SarprasKebutuhan::create($validated);

        return $this->respond($request, 'Usulan kebutuhan sarpras berhasil ditambahkan.', ['kebutuhan' => $item], 201);
    }

    public function updateKebutuhan(Request $request, SarprasKebutuhan $kebutuhan): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'tahun_rencana' => 'required|integer|min:2020|max:2099',
            'ruangan_id' => 'nullable|integer|exists:sarpras_ruangans,id',
            'jenis_kebutuhan' => ['required', Rule::in(array_keys(SarprasKebutuhan::JENIS_LABELS))],
            'kategori_kib' => ['required', Rule::in(array_keys(SarprasBarang::KATEGORI_KIB))],
            'nama_kebutuhan' => 'required|string|max:255',
            'spesifikasi' => 'nullable|string|max:2000',
            'volume' => 'required|numeric|gt:0',
            'satuan' => 'required|string|max:50',
            'estimasi_harga_satuan' => 'required|numeric|min:0',
            'id_barang_ssh' => 'nullable|string|max:80',
            'kode_rekening_ref' => 'nullable|string|max:60',
            'sumber_dana_rencana' => 'required|string|max:50',
            'prioritas' => ['required', Rule::in(array_keys(SarprasKebutuhan::PRIORITAS_LABELS))],
            'alasan_kebutuhan' => 'nullable|string|max:2000',
            'status' => ['nullable', Rule::in(array_keys(SarprasKebutuhan::STATUS_LABELS))],
            'foto_kondisi' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        if ($request->hasFile('foto_kondisi')) {
            if ($kebutuhan->foto_kondisi_path && Storage::disk('public')->exists($kebutuhan->foto_kondisi_path)) {
                Storage::disk('public')->delete($kebutuhan->foto_kondisi_path);
            }
            $validated['foto_kondisi_path'] = $request->file('foto_kondisi')->store('sarpras/kebutuhan', 'public');
        }
        unset($validated['foto_kondisi']);

        $validated['updated_by'] = $request->user()?->id;
        $kebutuhan->update($validated);

        return $this->respond($request, 'Usulan kebutuhan berhasil diperbarui.', ['kebutuhan' => $kebutuhan->fresh()]);
    }

    public function destroyKebutuhan(Request $request, SarprasKebutuhan $kebutuhan): JsonResponse|RedirectResponse
    {
        if ($kebutuhan->foto_kondisi_path && Storage::disk('public')->exists($kebutuhan->foto_kondisi_path)) {
            Storage::disk('public')->delete($kebutuhan->foto_kondisi_path);
        }
        $kebutuhan->delete();

        return $this->respond($request, 'Usulan kebutuhan berhasil dihapus.');
    }

    public function pushKebutuhanToPbd(Request $request, SarprasKebutuhan $kebutuhan): JsonResponse
    {
        if (! $request->user()?->canAccessModule('pbd_arkas', PermissionCatalog::LEVEL_WRITE)) {
            abort(403, 'Akses ditolak. Akun Anda tidak memiliki izin tulis untuk modul PBD ARKAS.');
        }

        $validated = $request->validate([
            'pbd_plan_id' => 'required|integer|exists:pbd_plans,id',
            'rkjp_item_id' => 'nullable|integer|exists:pbd_rkjp_items,id',
            'kegiatan_benahi' => 'nullable|string|max:500',
            'kegiatan_arkas' => 'nullable|string|max:500',
            'bulan_dianggarkan' => 'nullable|string|max:80',
        ]);

        $plan = PbdPlan::findOrFail((int) $validated['pbd_plan_id']);
        $arkasItem = $this->kebutuhanService->pushToPbdArkas($kebutuhan, $plan, $validated, $request->user()?->id);

        return response()->json([
            'success' => true,
            'message' => "Usulan berhasil dikirim ke PBD ARKAS {$plan->tahun_perencanaan}.",
            'arkas_item' => $arkasItem,
        ]);
    }

    public function searchSsh(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));
        $year = $request->filled('year') ? (int) $request->query('year') : (int) (RefBarang::query()->where('is_expired', false)->max('tahun') ?: now()->year);
        $limit = min(40, max(5, (int) $request->query('limit', 20)));

        $query = RefBarang::query()
            ->where('tahun', $year)
            ->where('is_expired', false);

        if ($keyword !== '') {
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($q) use ($keyword, $likeOp): void {
                $q->where('nama_barang', $likeOp, "%{$keyword}%")
                    ->orWhere('kode_rekening', $likeOp, "%{$keyword}%")
                    ->orWhere('rekening', $likeOp, "%{$keyword}%");
            });
        }

        $items = $query->orderBy('nama_barang')->take($limit)->get([
            'id_barang', 'nama_barang', 'kode_rekening', 'rekening', 'satuan', 'batas_atas',
        ]);

        return response()->json([
            'success' => true,
            'year' => $year,
            'items' => $items,
        ]);
    }

    // ─── Public QR Label View (Non-Sensitive Fields Only) ──────────

    public function showPublicLabel(Request $request, string $token): InertiaResponse
    {
        $barang = SarprasBarang::query()
            ->with('ruangan:id,kode_ruangan,nama_ruangan')
            ->where('qr_token', $token)
            ->firstOrFail();

        $sekolah = SekolahProfile::first(['nama_sekolah', 'npsn', 'alamat']);
        $user = $request->user();

        return Inertia::render('Sarpras/LabelView', [
            'sekolah' => [
                'nama_sekolah' => $sekolah?->nama_sekolah ?? 'Satuan Pendidikan',
                'npsn' => $sekolah?->npsn ?? '-',
            ],
            'item' => [
                'id' => $barang->id,
                'kode_barang' => $barang->kode_barang,
                'register_label' => $barang->registerLabel(),
                'nama_barang' => $barang->nama_barang,
                'merk_model' => $barang->merk_model,
                'kategori_kib_label' => SarprasBarang::KATEGORI_KIB[$barang->kategori_kib] ?? $barang->kategori_kib,
                'ruangan_nama' => $barang->ruangan?->nama_ruangan ?? 'Gudang Umum',
                'ruangan_kode' => $barang->ruangan?->kode_ruangan ?? '-',
                'tahun_perolehan' => $barang->tahun_perolehan,
                'jumlah_total' => $barang->jumlah_total,
                'jumlah_baik' => $barang->jumlah_baik,
                'jumlah_rusak_ringan' => $barang->jumlah_rusak_ringan,
                'jumlah_rusak_berat' => $barang->jumlah_rusak_berat,
                'status_aset' => $barang->status_aset,
                'foto_url' => $barang->foto_url,
            ],
            'canManage' => (bool) ($user?->canAccessModule('sarpras', PermissionCatalog::LEVEL_WRITE)),
            'qrSvg' => $this->qrService->toSvg(url('/sarpras/label/'.$barang->qr_token), 120),
        ]);
    }

    public function showBarangFoto(string $token): StreamedResponse
    {
        $barang = SarprasBarang::query()
            ->where('qr_token', $token)
            ->firstOrFail();

        abort_if(empty($barang->foto_path) || ! Storage::disk('public')->exists($barang->foto_path), 404);

        return Storage::disk('public')->response($barang->foto_path, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function showKebutuhanFoto(SarprasKebutuhan $kebutuhan): StreamedResponse
    {
        abort_if(empty($kebutuhan->foto_kondisi_path) || ! Storage::disk('public')->exists($kebutuhan->foto_kondisi_path), 404);

        return Storage::disk('public')->response($kebutuhan->foto_kondisi_path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function respond(Request $request, string $message, array $extra = [], int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge([
                'success' => true,
                'message' => $message,
            ], $extra), $status);
        }

        return redirect()->back()->with('success', $message);
    }
}
