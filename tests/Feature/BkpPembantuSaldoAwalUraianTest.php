<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplateDataResolver;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplatePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BkpPembantuSaldoAwalUraianTest extends TestCase
{
    use RefreshDatabase;

    private function createBaseScenario(int $tahun = 2026): array
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Muhammadiyah Soni',
            'npsn' => '40202255',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Santa No. 150',
        ]);

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS',
            'tanggal_sk_kepala_sekolah' => "{$tahun}-01-02",
            'bendahara' => 'Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BEND',
            'tanggal_sk_bendahara' => "{$tahun}-01-02",
            'komite' => 'Komite Sekolah',
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => $tahun,
            'sumber_dana' => 'reguler',
            'kode' => '07.05.01',
            'program' => 'Pengembangan Standar',
            'sub_program' => 'Administrasi',
            'uraian' => 'Belanja Materai',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.1.02.01.01.0027',
            'rincian_objek' => 'Belanja Benda Pos',
            'kategori' => 'Operasi',
        ]);

        return compact('bendahara', 'sekolah', 'penganggaran', 'kegiatan', 'rekening');
    }

    public function test_bkp_pembantu_tunai_uses_arkas_previous_month_label_across_all_outputs(): void
    {
        $ctx = $this->createBaseScenario(2026);
        $penganggaran = $ctx['penganggaran'];

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-02-10',
            'jumlah_dana' => 14500000,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2026-02-15',
            'jumlah_penarikan' => 14500000,
        ]);

        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $ctx['kegiatan']->id,
            'rekening_belanja_id' => $ctx['rekening']->id,
            'id_transaksi' => '001/BOSP/THP-I/2026',
            'tanggal_transaksi' => '2026-03-02',
            'jenis_transaksi' => 'tunai',
            'uraian' => 'Lunas bayar belanja materai',
            'anggaran' => 100000,
            'dibelanjakan' => 100000,
            'total_transaksi_kotor' => 100000,
            'is_bunga_record' => false,
        ]);

        // 1. Web API (api.bkp-pembantu.data) untuk Maret 2026 dan Januari 2026
        $maretResponse = $this->actingAs($ctx['bendahara'])
            ->getJson(route('api.bkp-pembantu.data', ['tahun' => 2026, 'bulan' => 'maret']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.saldoAwalTunai', 14500000)
            ->assertJsonPath('data.uraianSaldoAwalTunai', 'Saldo Tunai Bulan Februari 2026')
            ->assertJsonPath('data.uraian_saldo_awal_tunai', 'Saldo Tunai Bulan Februari 2026')
            ->assertJsonPath('data.currentSaldo', 14400000);

        $this->actingAs($ctx['bendahara'])
            ->getJson(route('api.bkp-pembantu.data', ['tahun' => 2026, 'bulan' => 'januari']))
            ->assertOk()
            ->assertJsonPath('data.uraianSaldoAwalTunai', 'Saldo Tunai Bulan Desember 2025')
            ->assertJsonPath('data.uraian_saldo_awal_tunai', 'Saldo Tunai Bulan Desember 2025');

        // 2. PDF, Excel & Partial HTML view output
        $this->actingAs($ctx['bendahara'])
            ->get(route('bkp-pembantu.cetak', ['tahun' => 2026, 'bulan' => 'maret']))
            ->assertOk();

        $this->actingAs($ctx['bendahara'])
            ->get(route('bkp-pembantu.excel', ['tahun' => 2026, 'bulan' => 'maret']))
            ->assertOk();

        $internal = $maretResponse->json();

        $report = [
            'tahun' => 2026,
            'bulan' => 'maret',
            'bulanAngkaStr' => '03',
            'items' => $internal['items'],
            'data' => $internal['data'],
            'sekolah' => $internal['sekolah'],
            'kepala_sekolah' => $internal['kepala_sekolah'],
            'bendahara' => $internal['bendahara'],
            'formatAkhirBulanLengkapHari' => 'Selasa, 31 Maret 2026',
            'formatTanggalAkhirBulanLengkap' => '31 Maret 2026',
        ];

        $pdfHtml = view('laporan.bkp_pembantu_tunai_pdf', [
            'reportData' => [$report],
            'paperSize' => 'F4',
            'orientation' => 'landscape',
            'fontSize' => '10pt',
            'sumberDana' => 'BOSP Reguler',
        ])->render();

        $this->assertStringContainsString('<td>Saldo Tunai Bulan Februari 2026</td>', $pdfHtml);
        $this->assertStringNotContainsString('<td>Saldo Kas Tunai</td>', $pdfHtml);
        $this->assertStringContainsString('Saldo Kas Tunai :', $pdfHtml);

        $excelHtml = view('laporan.bkp_pembantu_tunai_excel', [
            'reportData' => [$report],
            'sumberDana' => 'BOSP Reguler',
        ])->render();

        $this->assertStringContainsString('<td>Saldo Tunai Bulan Februari 2026</td>', $excelHtml);
        $this->assertStringNotContainsString('<td>Saldo Kas Tunai</td>', $excelHtml);
        $this->assertStringContainsString('Saldo Kas Tunai :', $excelHtml);

        $partialHtml = view('laporan.partials.bkp-pembantu-table', [
            'items' => $internal['items'],
            'data' => $internal['data'],
            'bulan' => 'maret',
            'tahun' => 2026,
            'bulanAngka' => 3,
        ])->render();

        $this->assertStringContainsString('Saldo Tunai Bulan Februari 2026', $partialHtml);
        $this->assertStringNotContainsString('Saldo Awal bulan Maret 2026', $partialHtml);

        // 3. Custom DOCX template payload builder
        $resolved = app(RekapitulasiTemplateDataResolver::class)->resolve(
            type: SpjTemplate::TYPE_BKP_PEMBANTU,
            variant: 'reguler',
            params: [
                'tahun' => 2026,
                'bulan' => 'maret',
            ],
        );

        $payload = app(RekapitulasiTemplatePayloadBuilder::class)->build(
            type: SpjTemplate::TYPE_BKP_PEMBANTU,
            resolved: $resolved,
            baseSchoolText: [],
            formatNumber: static fn (float|int $v): string => number_format((float) $v, 0, ',', '.'),
            formatRupiah: static fn (float|int $v): string => 'Rp. '.number_format((float) $v, 0, ',', '.'),
            terbilang: static fn (float|int $v): string => (string) $v,
        );

        $this->assertSame('Saldo Tunai Bulan Februari 2026', $payload['items'][0]['item_uraian']);
        $this->assertSame('14.500.000', $payload['items'][0]['item_penerimaan']);
        $this->assertSame('14.400.000', $payload['text']['saldo_akhir']);
    }
}
