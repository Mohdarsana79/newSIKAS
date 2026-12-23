<?php

namespace App\Http\Controllers;

use App\Exports\Sarpras\SarprasInventarisExport;
use App\Exports\Sarpras\SarprasKebutuhanExport;
use App\Exports\Sarpras\SarprasKirExport;
use App\Models\Penganggaran;
use App\Models\SarprasBarang;
use App\Models\SarprasKebutuhan;
use App\Models\SarprasRuangan;
use App\Models\SekolahProfile;
use App\Services\Sarpras\SarprasQrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SarprasExportController extends Controller
{
    public function __construct(
        protected SarprasQrCodeService $qrService,
    ) {}

    public function exportKir(Request $request, SarprasRuangan $ruangan): Response|BinaryFileResponse
    {
        $ruangan->loadMissing('penanggungJawabPtk');
        $barangs = SarprasBarang::query()
            ->where('ruangan_id', $ruangan->id)
            ->where('status_aset', '!=', SarprasBarang::STATUS_DIHAPUSKAN)
            ->orderBy('kode_barang')
            ->orderBy('tahun_perolehan')
            ->orderBy('register_awal')
            ->get();

        $sekolah = SekolahProfile::first();
        $penganggaran = Penganggaran::query()->orderByDesc('tahun_anggaran')->first();
        $format = strtolower((string) $request->query('format', 'pdf'));
        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $ruangan->kode_ruangan) ?: $ruangan->id;

        if ($format === 'xlsx' || $format === 'excel') {
            return Excel::download(
                new SarprasKirExport($ruangan, $barangs, $sekolah),
                "KIR_{$safeCode}.xlsx"
            );
        }

        $pdf = Pdf::loadView('sarpras.kir_pdf', [
            'ruangan' => $ruangan,
            'barangs' => $barangs,
            'sekolah' => $sekolah,
            'penganggaran' => $penganggaran,
        ]);
        $pdf->setPaper('A4', 'landscape');
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="KIR_'.$safeCode.'.pdf"',
        ]);
    }

    public function exportInventaris(Request $request): Response|BinaryFileResponse
    {
        $query = SarprasBarang::query()->with('ruangan:id,kode_ruangan,nama_ruangan');

        $includeArchived = filter_var($request->query('include_archived', false), FILTER_VALIDATE_BOOLEAN);
        if (! $includeArchived) {
            $query->where('status_aset', '!=', SarprasBarang::STATUS_DIHAPUSKAN);
        }

        if ($request->filled('ruangan_id')) {
            if ($request->query('ruangan_id') === 'none') {
                $query->whereNull('ruangan_id');
            } else {
                $query->where('ruangan_id', (int) $request->query('ruangan_id'));
            }
        }
        if ($request->filled('kategori_kib')) {
            $query->where('kategori_kib', (string) $request->query('kategori_kib'));
        }
        if ($request->filled('asal_perolehan')) {
            $query->where('asal_perolehan', (string) $request->query('asal_perolehan'));
        }
        if ($request->filled('tahun_perolehan')) {
            $query->where('tahun_perolehan', (int) $request->query('tahun_perolehan'));
        }
        if ($request->filled('tracking_mode')) {
            $query->where('tracking_mode', (string) $request->query('tracking_mode'));
        }
        if ($request->filled('kondisi')) {
            $kondisi = (string) $request->query('kondisi');
            match ($kondisi) {
                'baik' => $query->where('jumlah_baik', '>', 0),
                'rusak_ringan' => $query->where('jumlah_rusak_ringan', '>', 0),
                'rusak_berat' => $query->where('jumlah_rusak_berat', '>', 0),
                default => null,
            };
        }
        if ($request->filled('search')) {
            $like = '%'.strtolower(trim((string) $request->query('search'))).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(nama_barang) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(kode_barang) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(merk_model, \'\')) LIKE ?', [$like]);
            });
        }

        $barangs = $query->orderBy('kategori_kib')->orderBy('kode_barang')->orderBy('register_awal')->get();
        $format = strtolower((string) $request->query('format', 'pdf'));

        if ($format === 'xlsx' || $format === 'excel') {
            return Excel::download(
                new SarprasInventarisExport($barangs),
                'Buku_Inventaris_Sarpras.xlsx'
            );
        }

        $sekolah = SekolahProfile::first();
        $penganggaran = Penganggaran::query()->orderByDesc('tahun_anggaran')->first();
        $pdf = Pdf::loadView('sarpras.inventaris_pdf', [
            'barangs' => $barangs,
            'sekolah' => $sekolah,
            'penganggaran' => $penganggaran,
        ]);
        $pdf->setPaper('A4', 'landscape');
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Buku_Inventaris_Sarpras.pdf"',
        ]);
    }

    public function exportKebutuhan(Request $request): Response|BinaryFileResponse
    {
        $query = SarprasKebutuhan::query()->with('ruangan:id,kode_ruangan,nama_ruangan');

        $tahun = $request->filled('tahun_rencana') ? (int) $request->query('tahun_rencana') : null;
        if ($tahun) {
            $query->where('tahun_rencana', $tahun);
        }
        if ($request->filled('jenis_kebutuhan')) {
            $query->where('jenis_kebutuhan', (string) $request->query('jenis_kebutuhan'));
        }
        if ($request->filled('prioritas')) {
            $query->where('prioritas', (string) $request->query('prioritas'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('sumber_dana_rencana')) {
            $query->where('sumber_dana_rencana', (string) $request->query('sumber_dana_rencana'));
        }

        $kebutuhans = $query->orderByDesc('tahun_rencana')->orderByRaw("CASE prioritas WHEN 'tinggi' THEN 1 WHEN 'sedang' THEN 2 ELSE 3 END")->orderBy('id')->get();
        $format = strtolower((string) $request->query('format', 'pdf'));

        if ($format === 'xlsx' || $format === 'excel') {
            return Excel::download(
                new SarprasKebutuhanExport($kebutuhans, $tahun),
                'Usulan_Kebutuhan_Sarpras'.($tahun ? "_{$tahun}" : '').'.xlsx'
            );
        }

        $sekolah = SekolahProfile::first();
        $penganggaran = Penganggaran::query()->orderByDesc('tahun_anggaran')->first();
        $pdf = Pdf::loadView('sarpras.kebutuhan_pdf', [
            'kebutuhans' => $kebutuhans,
            'tahunRencana' => $tahun,
            'sekolah' => $sekolah,
            'penganggaran' => $penganggaran,
        ]);
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Usulan_Kebutuhan_Sarpras.pdf"',
        ]);
    }

    public function exportQrLabels(Request $request): Response
    {
        $query = SarprasBarang::query()
            ->with('ruangan:id,kode_ruangan,nama_ruangan')
            ->where('status_aset', '!=', SarprasBarang::STATUS_DIHAPUSKAN);

        $idsParam = trim((string) $request->query('ids', ''));
        if ($idsParam !== '') {
            $ids = array_values(array_filter(array_map('intval', explode(',', $idsParam))));
            if ($ids !== []) {
                $query->whereIn('id', $ids);
            }
        } elseif ($request->filled('ruangan_id')) {
            $query->where('ruangan_id', (int) $request->query('ruangan_id'));
        }

        $barangs = $query->orderBy('kode_barang')->orderBy('register_awal')->limit(240)->get();
        $sekolah = SekolahProfile::first();

        $labels = $barangs->map(function (SarprasBarang $b) {
            $url = url('/sarpras/label/'.$b->qr_token);

            return [
                'kode_barang' => $b->kode_barang,
                'register_label' => $b->registerLabel(),
                'nama_barang' => $b->nama_barang,
                'ruangan_nama' => $b->ruangan?->nama_ruangan ?? 'Gudang Umum',
                'tahun_perolehan' => $b->tahun_perolehan,
                'qr_data_uri' => $this->qrService->toDataUri($url, 150),
            ];
        })->all();

        $pdf = Pdf::loadView('sarpras.qr_labels_pdf', [
            'labels' => $labels,
            'sekolah' => $sekolah,
        ]);
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Stiker_QR_Sarpras.pdf"',
        ]);
    }
}
