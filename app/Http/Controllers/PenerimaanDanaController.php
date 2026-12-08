<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Models\PenerimaanDana;
use App\Services\ArkasEngineService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class PenerimaanDanaController extends Controller
{
    protected string $variant;

    protected string $Penganggaran;

    protected string $PenerimaanDana;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->PenerimaanDana = VariantConfig::getModelClass('penerimaan_dana', $this->variant);

            return $next($request);
        });
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        Log::info('Store Request Data:', $request->all());

        $fk = VariantConfig::penganggaranFk($this->variant);
        $penganggaranId = $request->input($fk) ?? $request->input('penganggaran_id');
        $penganggaran = $penganggaranId ? ($this->Penganggaran)::find($penganggaranId) : null;
        $validSumberDanaOptions = VariantConfig::sumberDanaOptions($this->variant);
        $tahap1Carryover = VariantConfig::sumberDanaTahap1($this->variant);
        $isDanaLainnya = $request->boolean('is_dana_lainnya');

        $validationRules = [
            'penganggaran_id' => 'required|exists:'.(new $this->Penganggaran)->getTable().',id',
            'is_dana_lainnya' => 'nullable|boolean',
            'sumber_dana' => $isDanaLainnya
                ? 'required|string|max:255'
                : 'required|string|in:'.implode(',', $validSumberDanaOptions),
            'tanggal_terima' => 'required|date',
            'jumlah_dana' => $isDanaLainnya ? 'required|numeric|min:1' : 'required|numeric|min:0',
        ];

        // Hanya validasi saldo_awal untuk varian yang punya konsep Tahap 1 carryover
        if (! $isDanaLainnya && $tahap1Carryover !== null) {
            $validationRules['saldo_awal'] = 'nullable|numeric|min:0';
            $validationRules['tanggal_saldo_awal'] = 'nullable|date';
        }

        // Sanitize currency inputs before validation (preserve '0' / 'Rp 0' as 0.0 instead of null)
        $parseCurrencyInput = static function ($value): ?float {
            if ($value === null || $value === '') {
                return null;
            }
            if (is_int($value) || is_float($value)) {
                return (float) $value;
            }
            $cleaned = trim(str_replace(['Rp', '.', ',', ' '], '', (string) $value));
            if ($cleaned === '' || ! is_numeric($cleaned)) {
                return null;
            }

            return (float) $cleaned;
        };

        $request->merge([
            'penganggaran_id' => $penganggaranId,
            'is_dana_lainnya' => $isDanaLainnya,
            'sumber_dana' => $isDanaLainnya ? trim((string) $request->input('sumber_dana', '')) : $request->input('sumber_dana'),
            'jumlah_dana' => $parseCurrencyInput($request->input('jumlah_dana')),
            'saldo_awal' => $request->has('saldo_awal') ? $parseCurrencyInput($request->input('saldo_awal')) : null,
            'tanggal_saldo_awal' => $request->tanggal_saldo_awal ?: null,
        ]);

        $validated = $request->validate($validationRules);

        try {
            // Validasi tahun anggaran - pastikan sesuai dengan penganggaran_id
            $penganggaran = $penganggaran ?? ($this->Penganggaran)::find($penganggaranId);
            if (! $penganggaran) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data penganggaran tidak ditemukan',
                ], 422);
            }

            if ($isDanaLainnya) {
                $tanggalTahun = Carbon::parse($validated['tanggal_terima'])->year;
                if ($tanggalTahun !== (int) $penganggaran->tahun_anggaran) {
                    return back()->withErrors([
                        'tanggal_terima' => 'Tanggal dana harus berada pada tahun anggaran '.$penganggaran->tahun_anggaran.'.',
                    ]);
                }
            } else {
                // Cek apakah sudah ada penerimaan dana standar untuk sumber dana ini
                $existingPenerimaan = ($this->PenerimaanDana)::where($fk, $penganggaranId)
                    ->where('is_dana_lainnya', false)
                    ->where('sumber_dana', $validated['sumber_dana'])
                    ->first();

                if ($existingPenerimaan) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Sumber dana ini sudah pernah ditambahkan',
                    ], 422);
                }
            }

            // saldo_awal hanya berlaku untuk Tahap 1 carryover standar; dana lainnya & tahap lain null
            if ($isDanaLainnya || $validated['sumber_dana'] !== $tahap1Carryover) {
                $validated['saldo_awal'] = null;
                $validated['tanggal_saldo_awal'] = null;
            }

            ($this->PenerimaanDana)::create([
                $fk => $penganggaranId,
                'sumber_dana' => $validated['sumber_dana'],
                'is_dana_lainnya' => $isDanaLainnya,
                'tanggal_terima' => $validated['tanggal_terima'],
                'jumlah_dana' => $validated['jumlah_dana'],
                'saldo_awal' => $validated['saldo_awal'] ?? null,
                'tanggal_saldo_awal' => $validated['tanggal_saldo_awal'] ?? null,
            ]);

            return redirect()->back()->with('success', 'Penerimaan dana berhasil disimpan');
        } catch (\Exception $e) {
            Log::error('Error storing penerimaan dana: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal menyimpan penerimaan dana: '.$e->getMessage());
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(PenerimaanDana $penerimaanDana)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PenerimaanDana $penerimaanDana)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PenerimaanDana $penerimaanDana)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $penerimaanDana = ($this->PenerimaanDana)::findOrFail($id);
            $penerimaanDana->delete();

            // Always redirect back for Inertia requests
            return redirect()->back()->with('success', 'Penerimaan Dana berhasil dihapus');
        } catch (\Exception $e) {
            Log::error('Error deleting penerimaan dana: '.$e->getMessage());

            // Always redirect back with error for Inertia requests
            return redirect()->back()->with('error', 'Gagal menghapus penerimaan dana: '.$e->getMessage());
        }
    }

    public function destroySaldoAwal($id)
    {
        try {
            $penerimaanDana = ($this->PenerimaanDana)::findOrFail($id);
            $penerimaanDana->delete();

            // Always redirect back for Inertia requests
            return redirect()->back()->with('success', 'Penerimaan Dana berhasil dihapus');
        } catch (\Exception $e) {
            Log::error('Error deleting penerimaan dana: '.$e->getMessage());

            // Always redirect back with error for Inertia requests
            return redirect()->back()->with('error', 'Gagal menghapus penerimaan dana: '.$e->getMessage());
        }
    }

    /**
     * Memeriksa data penerimaan dana (Tahap 1 / Tahap 2 / SiLPA & Saldo Awal) dari database ARKAS
     * untuk penganggaran dan varian BOSP aktif.
     */
    public function checkArkas(int $penganggaranId, ArkasEngineService $arkasEngine): JsonResponse
    {
        if (! VariantConfig::supportsArkas($this->variant)) {
            return response()->json([
                'status' => 'error',
                'exists' => false,
                'unsupported_variant' => true,
                'items' => [],
                'message' => 'Varian '.VariantConfig::title($this->variant).' tidak menarik data penerimaan dana dari database ARKAS.',
            ], 422);
        }

        $penganggaran = ($this->Penganggaran)::findOrFail($penganggaranId);
        $tahun = (int) $penganggaran->tahun_anggaran;
        $sumberDanaId = VariantConfig::arkasSumberDanaId($this->variant);

        $result = $arkasEngine->runScriptRaw(
            'check_penerimaan.py',
            [(string) $tahun, (string) $sumberDanaId],
            30
        );

        if (($result['status'] ?? null) === 'error' || isset($result['error'])) {
            return response()->json([
                'status' => 'error',
                'error_type' => (string) ($result['error_type'] ?? 'ARKAS_ERROR'),
                'message' => (string) ($result['message'] ?? $result['error'] ?? 'Gagal mengecek penerimaan dana di ARKAS.'),
            ], 422);
        }

        $fk = VariantConfig::penganggaranFk($this->variant);
        $recordedSumberDanas = ($this->PenerimaanDana)::where($fk, $penganggaran->id)
            ->where('is_dana_lainnya', false)
            ->pluck('sumber_dana')
            ->map(static fn ($val) => (string) $val)
            ->all();
        $recordedLookup = array_flip($recordedSumberDanas);

        $sumberDanaOptions = VariantConfig::sumberDanaOptions($this->variant);
        $tahap1Option = VariantConfig::sumberDanaTahap1($this->variant);
        $tahap2Option = VariantConfig::sumberDanaTahap2($this->variant);

        $saldoAwal = round((float) ($result['saldo_awal'] ?? 0), 2);
        $tanggalSaldoAwal = $saldoAwal > 0 && ! empty($result['tanggal_saldo_awal'])
            ? substr((string) $result['tanggal_saldo_awal'], 0, 10)
            : null;

        $rawItems = is_array($result['items'] ?? null) ? $result['items'] : [];
        $mappedItems = [];

        foreach ($rawItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $tahap = isset($item['tahap']) && is_numeric($item['tahap']) ? (int) $item['tahap'] : null;
            $jenisRaw = strtolower(trim((string) ($item['jenis'] ?? '')));
            if ($jenisRaw === 'silpa' || ($tahap2Option !== null && $tahap === 0)) {
                continue;
            }
            if ($tahap2Option !== null && count($sumberDanaOptions) >= 2) {
                $mappedSumberDana = $tahap === 2 ? $sumberDanaOptions[1] : $sumberDanaOptions[0];
            } else {
                $mappedSumberDana = $sumberDanaOptions[0] ?? VariantConfig::title($this->variant);
            }

            $supportsSaldoAwal = $tahap1Option !== null && $mappedSumberDana === $tahap1Option;
            $sourceRaw = (string) ($item['source'] ?? 'bku');

            $mappedItems[] = [
                'tahap' => $tahap,
                'sumber_dana' => $mappedSumberDana,
                'tanggal_terima' => ! empty($item['tanggal_terima']) ? substr((string) $item['tanggal_terima'], 0, 10) : '',
                'jumlah_dana' => round((float) ($item['jumlah_dana'] ?? 0), 2),
                'saldo_awal' => $supportsSaldoAwal && $saldoAwal > 0 ? $saldoAwal : null,
                'tanggal_saldo_awal' => $supportsSaldoAwal && $saldoAwal > 0 ? $tanggalSaldoAwal : null,
                'uraian' => trim((string) ($item['uraian'] ?? '')),
                'source' => $sourceRaw === 'salur' ? 'salur' : 'bku',
                'already_recorded' => isset($recordedLookup[$mappedSumberDana]),
            ];
        }

        $rawZeroStages = is_array($result['zero_amount_stages'] ?? null) ? $result['zero_amount_stages'] : [];
        $mappedZeroStages = [];
        $infoNotes = [];
        foreach ($rawZeroStages as $zeroItem) {
            if (! is_array($zeroItem)) {
                continue;
            }

            $tahap = isset($zeroItem['tahap']) && is_numeric($zeroItem['tahap']) ? (int) $zeroItem['tahap'] : null;
            if ($tahap2Option !== null && count($sumberDanaOptions) >= 2) {
                $mappedSumberDana = $tahap === 2 ? $sumberDanaOptions[1] : $sumberDanaOptions[0];
            } else {
                $mappedSumberDana = $sumberDanaOptions[0] ?? VariantConfig::title($this->variant);
            }

            $tglRaw = ! empty($zeroItem['tanggal_terima']) ? substr((string) $zeroItem['tanggal_terima'], 0, 10) : '';
            $tglLabel = '';
            if ($tglRaw !== '') {
                $parsed = \DateTime::createFromFormat('Y-m-d', $tglRaw);
                $tglLabel = $parsed ? $parsed->format('d/m/Y') : $tglRaw;
            }

            $note = $saldoAwal > 0
                ? "Penerimaan {$mappedSumberDana} tercatat Rp 0 di ARKAS".($tglLabel !== '' ? " ({$tglLabel})" : '').' karena penyaluran terpotong penuh oleh Saldo Awal / SiLPA tahun sebelumnya (Rp '.number_format($saldoAwal, 0, ',', '.').'), sehingga tidak perlu diinput terpisah.'
                : "Penerimaan {$mappedSumberDana} tercatat Rp 0 di ARKAS".($tglLabel !== '' ? " ({$tglLabel})" : '').'.';

            $mappedZeroStages[] = [
                'tahap' => $tahap,
                'sumber_dana' => $mappedSumberDana,
                'tanggal_terima' => $tglRaw,
                'jumlah_dana' => 0.0,
                'uraian' => trim((string) ($zeroItem['uraian'] ?? '')),
                'note' => $note,
            ];
            $infoNotes[] = $note;
        }

        $exists = (bool) ($result['exists'] ?? false) && (count($mappedItems) > 0 || $saldoAwal > 0);

        return response()->json([
            'status' => 'success',
            'exists' => $exists,
            'tahun' => $tahun,
            'sumber_dana_label' => (string) ($result['sumber_dana'] ?? VariantConfig::title($this->variant)),
            'saldo_awal' => $saldoAwal,
            'tanggal_saldo_awal' => $tanggalSaldoAwal,
            'items' => $mappedItems,
            'zero_amount_stages' => $mappedZeroStages,
            'info_notes' => $infoNotes,
            'message' => $exists
                ? null
                : (string) ($result['message'] ?? "Tidak ditemukan data penerimaan dana di ARKAS untuk Tahun {$tahun}."),
        ]);
    }

    /**
     * Get penerimaan dana by penganggaran ID
     */
    public function getByPenganggaran($penganggaran_id)
    {
        try {
            // Pastikan penganggaran_id adalah angka dan valid
            if (! is_numeric($penganggaran_id) || $penganggaran_id <= 0) {
                return response()->json([
                    'error' => 'Invalid penganggaran ID',
                ], 400);
            }

            $penerimaanDanas = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->orderBy('tanggal_terima', 'asc')
                ->get();

            return response()->json($penerimaanDanas);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to load data: '.$e->getMessage(),
            ], 500);
        }
    }

    protected function renderVariant($component, $props = [])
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
