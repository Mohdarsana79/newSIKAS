<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\Penganggaran;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\BukuKasService;
use App\Services\LaporanTahapDateResolver;
use App\Services\SpjTemplateService;
use App\Support\OfficialIdLabel;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SptjController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    protected string $PenerimaanDana;

    protected string $BukuKasUmum;

    protected string $Sptj;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->PenerimaanDana = VariantConfig::getModelClass('penerimaan_dana', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->Sptj = VariantConfig::getModelClass('sptj', $this->variant);

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $query = ($this->Sptj)::with(['penganggaran']);

        if ($request->has('search')) {
            $search = $request->search;
            $query->where('nomor_sptj', 'like', "%{$search}%");
        }

        $perPage = $request->input('per_page', 10);

        return response()->json($query->latest()->paginate($perPage));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            VariantConfig::penganggaranFk($this->variant) => 'required|exists:'.(new $this->Penganggaran)->getTable().',id',
            VariantConfig::penerimaanDanaFk($this->variant) => 'nullable|exists:'.(new $this->PenerimaanDana)->getTable().',id',
            VariantConfig::bkuFk($this->variant) => 'nullable|exists:'.(new $this->BukuKasUmum)->getTable().',id',
            'nomor_sptj' => [
                'required',
                'string',
                Rule::unique((new $this->Sptj)->getTable(), 'nomor_sptj'),
            ],
            'tanggal_sptj' => 'required|date',
            'tahap' => 'required|in:1,2',
            'tahap_satu' => 'required|numeric',
            'tahap_dua' => 'required|numeric',
            'jenis_belanja_pegawai' => 'required|numeric',
            'jenis_belanja_barang_jasa' => 'required|numeric',
            'jenis_belanja_modal' => 'required|numeric',
            'sisa_kas_tunai' => 'required|numeric',
            'sisa_dana_di_bank' => 'required|numeric',
            'custom_variables' => 'nullable|array',
            'custom_variables.*' => 'nullable|string|max:5000',
        ], [
            'nomor_sptj.unique' => 'Nomor SPTJ tersebut sudah digunakan.',
        ]);

        $validated['custom_variables'] = $this->sanitizeCustomVariables($validated['custom_variables'] ?? null);

        ($this->Sptj)::create($validated);

        return response()->json(['success' => true]);
    }

    public function update(Request $request, $id)
    {
        $sptj = ($this->Sptj)::findOrFail($id);

        $validated = $request->validate([
            VariantConfig::penganggaranFk($this->variant) => 'required|exists:'.(new $this->Penganggaran)->getTable().',id',
            VariantConfig::penerimaanDanaFk($this->variant) => 'nullable|exists:'.(new $this->PenerimaanDana)->getTable().',id',
            VariantConfig::bkuFk($this->variant) => 'nullable|exists:'.(new $this->BukuKasUmum)->getTable().',id',
            'nomor_sptj' => [
                'required',
                'string',
                Rule::unique((new $this->Sptj)->getTable(), 'nomor_sptj')->ignore($id),
            ],
            'tanggal_sptj' => 'required|date',
            'tahap' => 'required|in:1,2',
            'tahap_satu' => 'required|numeric',
            'tahap_dua' => 'required|numeric',
            'jenis_belanja_pegawai' => 'required|numeric',
            'jenis_belanja_barang_jasa' => 'required|numeric',
            'jenis_belanja_modal' => 'required|numeric',
            'sisa_kas_tunai' => 'required|numeric',
            'sisa_dana_di_bank' => 'required|numeric',
            'custom_variables' => 'nullable|array',
            'custom_variables.*' => 'nullable|string|max:5000',
        ], [
            'nomor_sptj.unique' => 'Nomor SPTJ tersebut sudah digunakan.',
        ]);

        if (array_key_exists('custom_variables', $validated)) {
            $validated['custom_variables'] = $this->sanitizeCustomVariables($validated['custom_variables']);
        }

        $sptj->update($validated);

        return response()->json(['success' => true]);
    }

    public function destroy($id)
    {
        ($this->Sptj)::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }

    public function getTahunAnggaran()
    {
        $sekolahId = auth()->user()->sekolah_id ?? 1;
        $tahuns = ($this->Penganggaran)::where('sekolah_id', $sekolahId)
            ->select('id', 'tahun_anggaran')
            ->orderBy('tahun_anggaran', 'desc')
            ->get();

        return response()->json($tahuns);
    }

    public function calculate(Request $request)
    {
        try {
            $tahun = $request->tahun_anggaran;
            $tahap = $request->tahap;
            $sekolahId = auth()->user()->sekolah_id ?? 1;

            $penganggaran = ($this->Penganggaran)::where('sekolah_id', $sekolahId)
                ->where('tahun_anggaran', $tahun)
                ->first();

            if (! $penganggaran) {
                return response()->json(['error' => "Data Penganggaran tidak ditemukan untuk tahun $tahun"], 404);
            }

            // 1. Penerimaan Dana (Receipts)
            if (str_contains($this->variant, 'silpa')) {
                // Untuk varian SiLPA, seluruh sisa dana/penerimaan dialokasikan di Tahap 1
                $tahapSatu = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                    ->sum('jumlah_dana');
                $tahapDua = 0;
            } else {
                // Logika untuk varian 2 Tahap (Reguler / Kinerja / BOS Daerah)
                $tahapSatu = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                    ->where(function ($q) {
                        $q->where('sumber_dana', 'like', '%Tahap 1%')
                            ->orWhere('sumber_dana', 'like', '%Tahap I%');
                    })->sum('jumlah_dana');

                $tahapDua = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                    ->where(function ($q) {
                        $q->where('sumber_dana', 'like', '%Tahap 2%')
                            ->orWhere('sumber_dana', 'like', '%Tahap II%');
                    })->sum('jumlah_dana');
            }

            // 2. Pengeluaran (Expenses)
            // Filter by date range based on requested Tahap (dinamis untuk BOS Daerah, Jan-Jun/Jul-Des untuk BOSP)
            $range = app(LaporanTahapDateResolver::class)->resolve($this->variant, $penganggaran->id, (int) $tahun, $tahap);

            $bkuEntries = (! $range['is_empty'] && $range['start'] && $range['end'])
                ? ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                    ->whereDate('tanggal_transaksi', '>=', $range['start'])
                    ->whereDate('tanggal_transaksi', '<=', $range['end'])
                    ->whereNotNull('rekening_belanja_id') // Only expenses have rekening?
                    ->with(['rekeningBelanja', 'kodeKegiatan'])
                    ->get()
                : collect();

            $p_pegawai = 0;
            $p_barang = 0;
            $p_modal = 0;

            // Kode Kegiatan prefixes for Belanja Pegawai
            $pegawaiPrefixes = ['07.12.01.', '07.12.02.', '07.12.03.', '07.12.04.'];

            foreach ($bkuEntries as $bku) {
                // Usually expenses are in 'pengeluaran' or 'total_transaksi_kotor'
                // Assuming 'pengeluaran' exists or 'jumlah_keluar'.
                // Spmth used 'total_transaksi_kotor'. Let's check if it's an expense or revenue.
                // Assuming if rekening_belanja_id is set, it IS an expense.

                $amount = $bku->pengeluaran ?? $bku->total_transaksi_kotor;
                // Note: Check actual column name in BKU table migration if needed.
                // migration 2026_01_17_000003_create_buku_kas_umums_table.php had 'pengeluaran' probably.
                // Assuming `pengeluaran` column. If null/0 check debit/credit.

                $kodeRekening = $bku->rekeningBelanja->kode_rekening ?? '';
                $kodeKegiatan = $bku->kodeKegiatan->kode ?? '';

                // Logic Classification

                // Check Belanja Pegawai based on Activity Code
                $isPegawai = false;
                foreach ($pegawaiPrefixes as $prefix) {
                    if (str_starts_with($kodeKegiatan, $prefix)) {
                        $isPegawai = true;
                        break;
                    }
                }

                if ($isPegawai) {
                    $p_pegawai += $amount;
                }
                // Check Belanja Modal based on Account Code (Strict 5.2)
                elseif (str_starts_with($kodeRekening, '5.2')) {
                    $p_modal += $amount;
                }
                // Default to Barang Jasa
                else {
                    $p_barang += $amount;
                }
            }

            // 3. Sisa Kas & Bank (Balances)
            $bukuKasService = app(BukuKasService::class);
            if (VariantConfig::usesDynamicTahapDateCutoff($this->variant)) {
                if ($range['is_empty'] || ! $range['end']) {
                    $sisaTunai = 0;
                    $sisaBank = 0;
                } else {
                    $sisaTunai = $bukuKasService->hitungSaldoTunaiSampaiTanggal($penganggaran->id, $range['end'], true);
                    $sisaBank = $bukuKasService->hitungSaldoBankSampaiTanggal($penganggaran->id, $range['end'], true);
                }
            } else {
                // Tahap 1 ends in June (6), Tahap 2 ends in December (12)
                $endMonth = $request->tahap == '1' ? 6 : 12;

                // hitungSaldoTunaiSebelumBulan gets balance *before* the given month.
                // So we pass endMonth + 1 to get the balance up to the end of endMonth.
                $sisaTunai = $bukuKasService->hitungSaldoTunaiSebelumBulan($penganggaran->id, $endMonth + 1);
                $sisaBank = $bukuKasService->hitungSaldoBankSebelumBulan($penganggaran->id, $endMonth + 1);
            }

            return response()->json([
                'tahap_satu' => $tahapSatu,
                'tahap_dua' => $tahapDua,
                'jenis_belanja_operasi' => $p_pegawai + $p_barang,
                'jenis_belanja_pegawai' => $p_pegawai,
                'jenis_belanja_barang_jasa' => $p_barang,
                'jenis_belanja_modal' => $p_modal,
                'sisa_kas_tunai' => $sisaTunai,
                'sisa_dana_di_bank' => $sisaBank,
                VariantConfig::penganggaranFk($this->variant) => $penganggaran->id,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage().' Line: '.$e->getLine()], 500);
        }
    }

    public function generatePdf($id)
    {
        $sptj = ($this->Sptj)::with(['penganggaran'])->findOrFail($id);

        // Manual/Implicit relations if explicit ones are missing in model or needed deeper
        // Assuming penganggaran has attributes like kepala_sekolah, nip_kepala_sekolah
        // We need 'sekolah' info. Usually penganggaran belongs to Sekolah.
        // We can load it manually if relations aren't perfect, but let's try strict.
        $penganggaran = $sptj->penganggaran;
        $sekolah = SekolahProfile::find($penganggaran->sekolah_id); // Fallback if no relation on model

        $paperSize = request()->input('paper_size', 'A4');
        $orientation = PdfPaperHelper::resolveOrientation(request()->input('orientation'), 'portrait');
        $fontSize = PdfPaperHelper::resolveFontSize(request()->input('font_size'), '12pt');

        $data = [
            'sumberDana' => VariantConfig::title($this->variant),
            'sptj' => $sptj,
            'sekolah' => $sekolah,
            'kepala_sekolah' => (object) [
                'nama' => $penganggaran->kepala_sekolah,
                'nip' => $penganggaran->nip_kepala_sekolah,
                'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
            ],
            'tanggal_cetak' => Carbon::parse($sptj->tanggal_sptj)->locale('id')->isoFormat('D MMMM Y'),
            'semester_text' => $sptj->tahap == '1' ? 'Semester I' : 'Semester II',
            'fontSize' => $fontSize,
        ];

        $pdf = Pdf::loadView('laporan.sptj_pdf', $data);
        $pdf->setPaper(PdfPaperHelper::resolvePaper($paperSize, 'A4'), $orientation);

        return $pdf->stream('sptj.pdf');
    }

    public function previewCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SPTJ,
            $template,
            $templateService,
            fn () => $this->loadSptjForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SPTJ_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_sptj ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SPTJ,
            $template,
            $templateService,
            fn () => $this->loadSptjForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SPTJ_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_sptj ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_SPTJ,
            $template,
            $templateService,
            fn () => $this->loadSptjForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SPTJ_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_sptj ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadSptjForCustom($id)
    {
        return ($this->Sptj)::with(['penganggaran'])->findOrFail($id);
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
