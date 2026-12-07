<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BkuJenisTransaksiBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kegiatan;

    protected RekeningBelanja $rekening;

    protected Rkas $rkas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Validasi Saldo BKU',
            'npsn' => '40208888',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 88',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bku_saldo',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Kepala Uji',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Ibu Bendahara Uji',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite Uji',
            'status_persetujuan' => 'disetujui',
        ]);

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Pelaksanaan Kegiatan',
            'uraian' => 'Kegiatan Uji BKU',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan Kantor',
            'kategori' => 'Barang dan Jasa',
        ]);

        $this->rkas = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Kertas A4',
            'bulan' => 'Januari',
            'jumlah' => 20,
            'satuan' => 'Rim',
            'harga_satuan' => 50000,
        ]);
    }

    private function buildBkuPayload(string $jenisTransaksi, int $jumlahBelanja = 500000, int $volume = 10, array $overrides = []): array
    {
        return array_merge([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => [$this->kegiatan->id],
            'kode_rekening_id' => [$this->rekening->id],
            'tanggal_nota' => '2026-01-20',
            'jenis_transaksi' => $jenisTransaksi,
            'nomor_nota' => 'BPU-001',
            'nama_toko' => 'Toko ATK Sejahtera',
            'nama_penerima_pembayaran' => null,
            'alamat_toko' => 'Jl. Ahmad Yani No. 10',
            'npwp' => '01.234.567.8-901.000',
            'uraian_opsional' => null,
            'bulan' => 'Januari',
            'uraian_items' => [[
                'id' => $this->rkas->id,
                'uraian_text' => 'Kertas A4',
                'satuan' => 'Rim',
                'jumlah_belanja' => $jumlahBelanja,
                'volume' => $volume,
                'harga_satuan' => 50000,
                'kegiatan_id' => $this->kegiatan->id,
                'rekening_id' => $this->rekening->id,
            ]],
        ], $overrides);
    }

    public function test_store_rejects_tunai_when_saldo_tunai_is_zero(): void
    {
        // Penerimaan non-tunai ada, namun belum ada penarikan tunai (saldo tunai = 0)
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 1000000,
        ]);

        // 1. Web redirect (Inertia)
        $this->actingAs($this->bendahara)
            ->from(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->post(route('bku.store'), $this->buildBkuPayload('tunai'))
            ->assertRedirect()
            ->assertSessionHasErrors([
                'jenis_transaksi' => 'Belum ada penerimaan pada jenis transaksi ini',
            ]);

        // 2. JSON 422
        $this->actingAs($this->bendahara)
            ->postJson(route('bku.store'), $this->buildBkuPayload('tunai'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jenis_transaksi'])
            ->assertJsonFragment([
                'jenis_transaksi' => ['Belum ada penerimaan pada jenis transaksi ini'],
            ]);

        $this->assertSame(0, BukuKasUmum::where('penganggaran_id', $this->penganggaran->id)->count());
    }

    public function test_store_rejects_non_tunai_when_saldo_non_tunai_is_zero(): void
    {
        // Seluruh penerimaan ditarik menjadi tunai -> saldo non-tunai = 0
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 1000000,
        ]);
        PenarikanTunai::create([
            'penganggaran_id' => $this->penganggaran->id,
            'tanggal_penarikan' => '2026-01-12',
            'jumlah_penarikan' => 1000000,
        ]);

        $this->actingAs($this->bendahara)
            ->from(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->post(route('bku.store'), $this->buildBkuPayload('non-tunai'))
            ->assertRedirect()
            ->assertSessionHasErrors([
                'jenis_transaksi' => 'Belum ada penerimaan pada jenis transaksi ini',
            ]);

        $this->assertSame(0, BukuKasUmum::where('penganggaran_id', $this->penganggaran->id)->count());
    }

    public function test_update_allows_existing_transaction_when_remaining_saldo_is_zero_and_jenis_unchanged(): void
    {
        // Penerimaan 1.000.000 lalu seluruhnya dibelanjakan non-tunai -> sisa saldo non-tunai = 0
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 1000000,
        ]);

        $this->actingAs($this->bendahara)
            ->from(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->post(route('bku.store'), $this->buildBkuPayload('non-tunai', 1000000, 20))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $bku = BukuKasUmum::where('penganggaran_id', $this->penganggaran->id)->firstOrFail();

        $this->actingAs($this->bendahara)
            ->from(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->put(route('bku.update', $bku->id), $this->buildBkuPayload('non-tunai', 1000000, 20, [
                'nama_toko' => 'Toko ATK Diperbarui',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $this->assertDatabaseHas('buku_kas_umums', [
            'id' => $bku->id,
            'jenis_transaksi' => 'non-tunai',
            'nama_toko' => 'Toko ATK Diperbarui',
        ]);
    }

    public function test_update_rejects_switching_to_jenis_transaksi_with_zero_saldo(): void
    {
        // Penerimaan non-tunai 1.000.000, tidak ada penarikan tunai (saldo tunai = 0)
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 1000000,
        ]);

        $this->actingAs($this->bendahara)
            ->from(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->post(route('bku.store'), $this->buildBkuPayload('non-tunai', 500000, 10))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bku = BukuKasUmum::where('penganggaran_id', $this->penganggaran->id)->firstOrFail();

        // Ubah ke 'tunai' saat saldoTunai = 0 -> ditolak
        $this->actingAs($this->bendahara)
            ->from(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->put(route('bku.update', $bku->id), $this->buildBkuPayload('tunai', 500000, 10))
            ->assertRedirect()
            ->assertSessionHasErrors([
                'jenis_transaksi' => 'Belum ada penerimaan pada jenis transaksi ini',
            ]);

        $this->assertDatabaseHas('buku_kas_umums', [
            'id' => $bku->id,
            'jenis_transaksi' => 'non-tunai',
        ]);
    }
}
