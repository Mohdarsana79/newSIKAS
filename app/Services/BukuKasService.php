<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Models\PenerbitanCek;
use App\Models\Penganggaran;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BukuKasService
{
    private ?string $explicitVariant = null;

    public function __construct(?string $variant = null)
    {
        $this->explicitVariant = $variant;
    }

    public function getVariant(): string
    {
        if ($this->explicitVariant) {
            return $this->explicitVariant;
        }

        return app()->bound('variant') ? app('variant') : 'reguler';
    }

    public function __get(string $name)
    {
        if ($name === 'variant') {
            return $this->getVariant();
        }

        $variant = $this->getVariant();

        $modelMapping = [
            'BukuKasUmum' => 'bku',
            'PenerimaanDana' => 'penerimaan_dana',
            'PenarikanTunai' => 'penarikan_tunai',
            'SetorTunai' => 'setor_tunai',
            'Penganggaran' => 'penganggaran',
            'Sts' => 'sts',
        ];

        if (array_key_exists($name, $modelMapping)) {
            return VariantConfig::getModelClass($modelMapping[$name], $variant);
        }

        throw new \Exception('Undefined property: '.static::class."::\${$name}");
    }

    /**
     * Hitung saldo pajak sebelum bulan tertentu
     */
    public function hitungSaldoPajakSebelumBulan($penganggaran_id, $bulanTarget, $tahun)
    {
        try {
            if ($bulanTarget == 1) {
                return 0;
            }

            // Penerimaan Pajak (Berdasarkan Tanggal Transaksi)
            $pajakDiterima = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where(function ($query) {
                    $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                })
                ->whereMonth('tanggal_transaksi', '<', $bulanTarget)
                ->whereYear('tanggal_transaksi', $tahun)
                ->sum(DB::raw('COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)'));

            // Pengeluaran Pajak (Setor) dihitung terpisah antara Pajak Pusat (NTPN) dan Pajak Daerah (SSPD/PB1)
            $pajakDisetor = $this->sumDisetorPajakSplit(
                $penganggaran_id,
                static function (Builder $query, string $dateCol) use ($bulanTarget, $tahun): void {
                    $query->whereMonth($dateCol, '<', $bulanTarget)
                        ->whereYear($dateCol, $tahun);
                }
            );

            return max(0, $pajakDiterima - $pajakDisetor);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoPajakSebelumBulan: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Hitung saldo bank sebelum bulan tertentu - VERSI DIPERBAIKI
     */
    public function hitungSaldoBankSebelumBulan($penganggaran_id, $bulanTarget)
    {
        try {
            Log::info('=== HITUNG SALDO BANK SEBELUM BULAN - VERSI DIPERBAIKI ===', [
                'penganggaran_id' => $penganggaran_id,
                'bulan_target' => $bulanTarget,
            ]);

            // Jika bulan target adalah Januari (1), maka saldo awal adalah 0
            if ($bulanTarget == 1) {
                Log::info('Saldo awal Januari = 0');

                return 0;
            }

            // Hitung total penerimaan dana sampai bulan sebelumnya
            $penerimaanDanas = ($this->PenerimaanDana)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_terima', '<', $bulanTarget)
                ->get();

            $totalPenerimaan = $penerimaanDanas->sum(function ($penerimaan) {
                $total = $penerimaan->jumlah_dana;
                if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                    $total += $penerimaan->saldo_awal;
                }

                return $total;
            });

            Log::info('Total Penerimaan Dana sampai bulan sebelumnya:', ['total' => $totalPenerimaan]);

            // Hitung total penarikan tunai sampai bulan sebelumnya
            $totalPenarikanSampaiBulanSebelumnya = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_penarikan', '<', $bulanTarget)
                ->sum('jumlah_penarikan');

            Log::info('Total Penarikan sampai bulan sebelumnya:', ['total' => $totalPenarikanSampaiBulanSebelumnya]);

            // Hitung total setor tunai (pengembalian kas tunai ke rekening bank) sampai bulan sebelumnya
            $totalSetorTunaiSampaiBulanSebelumnya = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_setor', '<', $bulanTarget)
                ->sum('jumlah_setor');

            Log::info('Total Setor Tunai sampai bulan sebelumnya:', ['total' => $totalSetorTunaiSampaiBulanSebelumnya]);

            // Hitung bunga bank sampai bulan sebelumnya
            $totalBungaSampaiBulanSebelumnya = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bunga_record', true)
                ->whereMonth('tanggal_transaksi', '<', $bulanTarget)
                ->sum('bunga_bank');

            Log::info('Total Bunga sampai bulan sebelumnya:', ['total' => $totalBungaSampaiBulanSebelumnya]);

            // Hitung pajak bunga sampai bulan sebelumnya
            $totalPajakBungaSampaiBulanSebelumnya = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bunga_record', true)
                ->whereMonth('tanggal_transaksi', '<', $bulanTarget)
                ->sum('pajak_bunga_bank');

            Log::info('Total Pajak Bunga sampai bulan sebelumnya:', ['total' => $totalPajakBungaSampaiBulanSebelumnya]);

            // PERBAIKAN: Hitung total belanja NON-TUNAI sampai bulan sebelumnya
            $totalBelanjaNonTunaiSampaiBulanSebelumnya = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'non-tunai')
                ->whereMonth('tanggal_transaksi', '<', $bulanTarget)
                ->sum('total_transaksi_kotor');

            Log::info('Total Belanja Non-Tunai sampai bulan sebelumnya:', ['total' => $totalBelanjaNonTunaiSampaiBulanSebelumnya]);

            // PERBAIKAN: Hitung total STS (Buku Bank) sampai bulan sebelumnya
            $totalStsSampaiBulanSebelumnya = ($this->Sts)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bkp', true)
                ->whereMonth('tanggal_bayar', '<', $bulanTarget)
                ->sum('jumlah_bayar');

            Log::info('Total STS sampai bulan sebelumnya:', ['total' => $totalStsSampaiBulanSebelumnya]);

            // PERBAIKAN: Hitung TRK Saldo Awal sampai bulan sebelumnya
            $totalTrkSampaiBulanSebelumnya = 0;
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);
            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->tanggal_trk_saldo_awal) {
                $bulanTrk = Carbon::parse($penganggaran->tanggal_trk_saldo_awal)->month;
                if ($bulanTrk < $bulanTarget) {
                    $totalTrkSampaiBulanSebelumnya = $penganggaran->jumlah_trk_saldo_awal;
                }
            }

            Log::info('Total TRK sampai bulan sebelumnya:', ['total' => $totalTrkSampaiBulanSebelumnya]);

            // PERBAIKAN: Hitung total pajak (Diterima - Disetor) sampai bulan sebelumnya untuk Non-Tunai
            $pajakSetting = app(RekapPajakSettingService::class);
            if ($pajakSetting->isHidePajakBkpBank()) {
                $saldoPajakNonTunai = 0;
            } else {
                $pajakDiterimaNonTunai = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                    ->where('jenis_transaksi', 'non-tunai')
                    ->where('is_bunga_record', false)
                    ->whereMonth('tanggal_transaksi', '<', $bulanTarget)
                    ->sum(DB::raw('COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)'));

                $pajakDisetorNonTunai = $this->sumDisetorPajakSplit(
                    $penganggaran_id,
                    static function (Builder $query, string $dateCol) use ($bulanTarget): void {
                        $query->whereMonth($dateCol, '<', $bulanTarget);
                    },
                    'non-tunai'
                );

                $saldoPajakNonTunai = $pajakDiterimaNonTunai - $pajakDisetorNonTunai;
            }

            Log::info('Total Saldo Pajak Non-Tunai sampai bulan sebelumnya:', ['total' => $saldoPajakNonTunai]);

            $netPenerbitanCekSebelumnya = PenerbitanCek::netBeforeMonth($this->getVariant(), $penganggaran, (int) $bulanTarget);

            // PERBAIKAN: Rumus saldo bank yang benar (termasuk setor tunai kembali ke rekening bank)
            $saldoBank = $totalPenerimaan
                + $totalSetorTunaiSampaiBulanSebelumnya
                - $totalPenarikanSampaiBulanSebelumnya
                + $totalBungaSampaiBulanSebelumnya
                - $totalPajakBungaSampaiBulanSebelumnya
                - $totalBelanjaNonTunaiSampaiBulanSebelumnya
                - $totalStsSampaiBulanSebelumnya
                - $totalTrkSampaiBulanSebelumnya
                + $saldoPajakNonTunai
                + $netPenerbitanCekSebelumnya;

            Log::info('Perhitungan Saldo Bank Sebelum Bulan - VERSI DIPERBAIKI', [
                'penganggaran_id' => $penganggaran_id,
                'bulan_target' => $bulanTarget,
                'total_penerimaan' => $totalPenerimaan,
                'total_setor_tunai_sampai_bulan_sebelumnya' => $totalSetorTunaiSampaiBulanSebelumnya,
                'total_penarikan_sampai_bulan_sebelumnya' => $totalPenarikanSampaiBulanSebelumnya,
                'total_bunga_sampai_bulan_sebelumnya' => $totalBungaSampaiBulanSebelumnya,
                'total_pajak_bunga_sampai_bulan_sebelumnya' => $totalPajakBungaSampaiBulanSebelumnya,
                'total_belanja_non_tunai_sampai_bulan_sebelumnya' => $totalBelanjaNonTunaiSampaiBulanSebelumnya,
                'saldo_bank' => $saldoBank,
            ]);

            return max(0, $saldoBank);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoBankSebelumBulan: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Hitung saldo tunai sebelum bulan tertentu - DIPERBAIKI
     */
    public function hitungSaldoTunaiSebelumBulan($penganggaran_id, $bulanTarget)
    {
        try {
            // Jika bulan target adalah Januari (1), maka saldo awal adalah 0
            if ($bulanTarget == 1) {
                return 0;
            }

            // Hitung total penarikan tunai sampai bulan sebelumnya
            $totalPenarikanSampaiBulanSebelumnya = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_penarikan', '<=', $bulanTarget - 1)
                ->sum('jumlah_penarikan');

            // Hitung total setor tunai sampai bulan sebelumnya
            $totalSetorSampaiBulanSebelumnya = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_setor', '<=', $bulanTarget - 1)
                ->sum('jumlah_setor');

            // Hitung total belanja tunai sampai bulan sebelumnya
            $belanjaTunaiSampaiBulanSebelumnya = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('jenis_transaksi', 'tunai')
                ->whereMonth('tanggal_transaksi', '<=', $bulanTarget - 1)
                ->sum('total_transaksi_kotor');

            // PERBAIKAN: Hitung total pajak (Diterima - Disetor) sampai bulan sebelumnya untuk Tunai
            $pajakSetting = app(RekapPajakSettingService::class);
            if ($pajakSetting->isHidePajakBkpTunai()) {
                $saldoPajakTunai = 0;
            } else {
                $pajakDiterimaTunai = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                    ->where('jenis_transaksi', 'tunai')
                    ->where('is_bunga_record', false)
                    ->whereMonth('tanggal_transaksi', '<=', $bulanTarget - 1)
                    ->sum(DB::raw('COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)'));

                $pajakDisetorTunai = $this->sumDisetorPajakSplit(
                    $penganggaran_id,
                    static function (Builder $query, string $dateCol) use ($bulanTarget): void {
                        $query->whereMonth($dateCol, '<=', $bulanTarget - 1);
                    },
                    'tunai'
                );

                $saldoPajakTunai = $pajakDiterimaTunai - $pajakDisetorTunai;
            }

            $saldoTunai = ($totalPenarikanSampaiBulanSebelumnya - $totalSetorSampaiBulanSebelumnya) - $belanjaTunaiSampaiBulanSebelumnya + $saldoPajakTunai;

            Log::info('Perhitungan Saldo Tunai Sebelum Bulan - DIPERBAIKI', [
                'penganggaran_id' => $penganggaran_id,
                'bulan_target' => $bulanTarget,
                'total_penarikan' => $totalPenarikanSampaiBulanSebelumnya,
                'total_setor' => $totalSetorSampaiBulanSebelumnya,
                'belanja_tunai' => $belanjaTunaiSampaiBulanSebelumnya,
                'saldo_tunai' => $saldoTunai,
            ]);

            return max(0, $saldoTunai);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoTunaiSebelumBulan: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Hitung total dana tersedia berdasarkan penerimaan dana
     */
    public function hitungTotalDanaTersedia($penganggaran_id)
    {
        try {
            // Ambil semua penerimaan dana untuk penganggaran tertentu
            $penerimaanDanas = ($this->PenerimaanDana)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)->get();

            $totalDana = 0;

            foreach ($penerimaanDanas as $penerimaan) {
                // Untuk BOSP Reguler Tahap 1, tambahkan saldo_awal jika ada
                if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                    $totalDana += $penerimaan->saldo_awal;
                }

                // Tambahkan jumlah dana untuk semua sumber
                $totalDana += $penerimaan->jumlah_dana;
            }

            // --- PENGURANGAN TRK SALDO AWAL (JIKA ADA) ---
            $penganggaran = null;
            if ($penerimaanDanas->isNotEmpty()) {
                $penganggaran = $penerimaanDanas->first()->penganggaran;
            } else {
                $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);
            }

            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->jumlah_trk_saldo_awal) {
                $totalDana -= $penganggaran->jumlah_trk_saldo_awal;
                Log::info('Dikurangi TRK Saldo Awal', ['jumlah' => $penganggaran->jumlah_trk_saldo_awal]);
            }

            // --- PENGURANGAN STS YANG MASUK BUKU BANK (JIKA ADA) ---
            // Data STS yang sudah di-"Check STS" (masuk Buku Bank) mengurangi saldo yang tersedia di bank?
            // Biasanya STS adalah penyetoran sisa kas / bunga ke kas daerah/negara.
            // Jika sudah ditarik/disetor dari rekening sekolah, maka mengurangi saldo bank sekolah.
            // Asumsi: STS yang is_bkp=true adalah pengeluaran dari buku bank.

            $totalSts = ($this->Sts)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bkp', true)
                ->sum('jumlah_bayar');

            if ($totalSts > 0) {
                $totalDana -= $totalSts;
                Log::info('Dikurangi STS Buku Bank', ['jumlah' => $totalSts]);
            }

            $netPenerbitanCek = PenerbitanCek::netForPenganggaran($this->getVariant(), $penganggaran);
            if ($netPenerbitanCek !== 0.0) {
                $totalDana += $netPenerbitanCek;
            }

            return max(0, $totalDana);
        } catch (\Exception $e) {
            Log::error('Error menghitung total dana tersedia: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Helper function untuk konversi bulan
     */
    public function convertBulanToNumber($bulan)
    {
        $bulan = (string) $bulan;

        if (is_numeric($bulan)) {
            $angka = (int) $bulan;
            if ($angka >= 1 && $angka <= 12) {
                return $angka;
            }
        }

        $bulanList = [
            'Januari' => 1,
            'Februari' => 2,
            'Maret' => 3,
            'April' => 4,
            'Mei' => 5,
            'Juni' => 6,
            'Juli' => 7,
            'Agustus' => 8,
            'September' => 9,
            'Oktober' => 10,
            'November' => 11,
            'Desember' => 12,
        ];

        return $bulanList[ucfirst(strtolower($bulan))] ?? 1;
    }

    /**
     * Get nama bulan dari angka (Helper function)
     */
    public function convertNumberToBulan($angka)
    {
        $bulanList = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $bulanList[$angka] ?? 'Januari';
    }

    /**
     * Hitung saldo tunai dan non-tunai
     */
    public function hitungSaldoTunaiNonTunai($penganggaran_id)
    {
        try {
            Log::info('=== PERHITUNGAN SALDO DIMULAI ===', ['penganggaran_id' => $penganggaran_id]);

            // 1. Hitung total penerimaan dana (termasuk saldo awal)
            $penerimaanDanas = ($this->PenerimaanDana)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)->get();
            $totalPenerimaan = $penerimaanDanas->sum(function ($penerimaan) {
                $total = $penerimaan->jumlah_dana;
                if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                    $total += $penerimaan->saldo_awal;
                }

                return $total;
            });

            Log::info('Total Penerimaan', ['total' => $totalPenerimaan]);

            // 2. Hitung total penarikan dan setor tunai
            $totalPenarikan = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)->sum('jumlah_penarikan');
            $totalSetor = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)->sum('jumlah_setor');
            $netTunai = $totalPenarikan - $totalSetor;

            Log::info('Transaksi Tunai', [
                'penarikan' => $totalPenarikan,
                'setor' => $totalSetor,
                'net' => $netTunai,
            ]);

            // 3. Hitung total belanja (gunakan total_transaksi_kotor)
            $totalBelanja = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->sum('total_transaksi_kotor');

            Log::info('Total Belanja', ['total' => $totalBelanja]);

            // 4. Hitung belanja tunai dan non-tunai
            $belanjaTunai = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('jenis_transaksi', 'tunai')
                ->sum('total_transaksi_kotor');

            $belanjaNonTunai = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('jenis_transaksi', 'non-tunai')
                ->sum('total_transaksi_kotor');

            Log::info('Detail Belanja', [
                'tunai' => $belanjaTunai,
                'non_tunai' => $belanjaNonTunai,
            ]);

            // 5. Hitung saldo tunai
            $saldoTunai = $netTunai - $belanjaTunai;

            // 6. Hitung saldo non-tunai
            $saldoNonTunai = $totalPenerimaan - $belanjaNonTunai - $saldoTunai;

            // --- PENGURANGAN TRK SALDO AWAL (JIKA ADA) pada Non Tunai ---
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);
            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->jumlah_trk_saldo_awal) {
                $saldoNonTunai -= $penganggaran->jumlah_trk_saldo_awal;
            }

            // --- PENGURANGAN STS YANG MASUK BUKU BANK (JIKA ADA) pada Non Tunai ---
            $totalSts = ($this->Sts)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bkp', true)
                ->sum('jumlah_bayar');

            if ($totalSts > 0) {
                $saldoNonTunai -= $totalSts;
            }

            $netPenerbitanCek = PenerbitanCek::netForPenganggaran($this->getVariant(), $penganggaran);
            if ($netPenerbitanCek !== 0.0) {
                $saldoNonTunai += $netPenerbitanCek;
            }

            // 7. Validasi konsistensi data
            $totalSaldo = $saldoTunai + $saldoNonTunai;
            $totalSeharusnya = $totalPenerimaan - $totalBelanja;

            // Adjust Total Seharusnya to also account for the deductions
            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->jumlah_trk_saldo_awal) {
                $totalSeharusnya -= $penganggaran->jumlah_trk_saldo_awal;
            }
            if ($totalSts > 0) {
                $totalSeharusnya -= $totalSts;
            }
            if ($netPenerbitanCek !== 0.0) {
                $totalSeharusnya += $netPenerbitanCek;
            }

            $selisih = $totalSeharusnya - $totalSaldo;

            Log::info('Validasi Saldo', [
                'saldo_tunai' => $saldoTunai,
                'saldo_non_tunai' => $saldoNonTunai,
                'total_saldo' => $totalSaldo,
                'total_seharusnya' => $totalSeharusnya,
                'selisih' => $selisih,
            ]);

            // 8. Jika ada selisih signifikan, koreksi saldo non-tunai
            if (abs($selisih) > 1000) {
                Log::warning('Koreksi saldo diperlukan', ['selisih' => $selisih]);
                $saldoNonTunai = $totalSeharusnya - $saldoTunai;
            }

            $result = [
                'tunai' => max(0, $saldoTunai),
                'non_tunai' => max(0, $saldoNonTunai),
                'total_dana_tersedia' => max(0, $totalSeharusnya), // Corrected to use the ADJUSTED total
                'total_penerimaan' => $totalPenerimaan,
                'total_belanja' => $totalBelanja,
                'belanja_tunai' => $belanjaTunai,
                'belanja_non_tunai' => $belanjaNonTunai,
                'net_tunai' => $netTunai,
                'selisih' => $selisih,
            ];

            Log::info('=== HASIL PERHITUNGAN SALDO ===', $result);

            return $result;
        } catch (\Exception $e) {
            Log::error('Error dalam hitungSaldoTunaiNonTunai: '.$e->getMessage());

            return [
                'tunai' => 0,
                'non_tunai' => 0,
                'total_dana_tersedia' => 0,
                'total_penerimaan' => 0,
                'total_belanja' => 0,
                'belanja_tunai' => 0,
                'belanja_non_tunai' => 0,
                'net_tunai' => 0,
                'selisih' => 0,
            ];
        }
    }

    /**
     * Hitung saldo akhir BKP Bank untuk bulan tertentu - DIPERBAIKI LAGI
     */
    public function hitungSaldoAkhirBkpBank($penganggaran_id, $tahun, $bulan)
    {
        try {
            $bulanAngka = $this->convertBulanToNumber($bulan);

            Log::info('=== HITUNG SALDO AKHIR BKP BANK - DIPERBAIKI ===', [
                'penganggaran_id' => $penganggaran_id,
                'tahun' => $tahun,
                'bulan' => $bulan,
                'bulan_angka' => $bulanAngka,
            ]);

            // Hitung saldo awal BKP Bank untuk bulan ini
            $saldoAwalBank = 0;
            if ($bulanAngka > 1) {
                // Ambil saldo akhir dari bulan sebelumnya
                $bulanSebelumnyaAngka = $bulanAngka - 1;
                $bulanSebelumnyaNama = array_search($bulanSebelumnyaAngka, [
                    'Januari' => 1,
                    'Februari' => 2,
                    'Maret' => 3,
                    'April' => 4,
                    'Mei' => 5,
                    'Juni' => 6,
                    'Juli' => 7,
                    'Agustus' => 8,
                    'September' => 9,
                    'Oktober' => 10,
                    'November' => 11,
                    'Desember' => 12,
                ]);

                if ($bulanSebelumnyaNama) {
                    $saldoAwalBank = $this->hitungSaldoAkhirBkpBank($penganggaran_id, $tahun, $bulanSebelumnyaNama);
                }
            } else {
                // Untuk bulan Januari, hitung penerimaan dana di bulan Januari
                // PERBAIKAN: Hitung juga saldo_awal jika ada (sesuai logika hitungTotalDanaTersedia)
                $penerimaanJanuari = ($this->PenerimaanDana)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                    ->whereYear('tanggal_terima', $tahun)
                    ->whereMonth('tanggal_terima', 1)
                    ->get();

                $saldoAwalBank = $penerimaanJanuari->sum(function ($penerimaan) {
                    $total = $penerimaan->jumlah_dana;
                    if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                        $total += $penerimaan->saldo_awal;
                    }

                    return $total;
                });

                Log::info('Penerimaan Dana Januari:', ['total' => $saldoAwalBank]);
            }

            // Data untuk bulan ini dari BKP Bank
            $penarikanTunais = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereYear('tanggal_penarikan', $tahun)
                ->whereMonth('tanggal_penarikan', $bulanAngka)
                ->get();

            $totalSetorTunai = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereYear('tanggal_setor', $tahun)
                ->whereMonth('tanggal_setor', $bulanAngka)
                ->sum('jumlah_setor');

            $bungaRecord = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bunga_record', true)
                ->whereYear('tanggal_transaksi', $tahun)
                ->whereMonth('tanggal_transaksi', $bulanAngka)
                ->first();

            $totalPenarikan = $penarikanTunais->sum('jumlah_penarikan');
            $totalBunga = $bungaRecord ? $bungaRecord->bunga_bank : 0;
            $totalPajakBunga = $bungaRecord ? $bungaRecord->pajak_bunga_bank : 0;

            // --- HITUNG STS BUKU BANK ---
            $totalSts = ($this->Sts)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bkp', true)
                ->whereYear('tanggal_bayar', $tahun)
                ->whereMonth('tanggal_bayar', $bulanAngka)
                ->sum('jumlah_bayar');

            // --- HITUNG TRK SALDO AWAL (JIKA ADA) ---
            $totalTrk = 0;
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id); // Fetch penganggaran to check TRK
            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->tanggal_trk_saldo_awal) {
                $tglTrk = Carbon::parse($penganggaran->tanggal_trk_saldo_awal);
                if ($tglTrk->year == $tahun && $tglTrk->month == $bulanAngka) {
                    $totalTrk = $penganggaran->jumlah_trk_saldo_awal;
                }
            }

            // PERBAIKAN: Untuk bulan selain Januari, tambahkan penerimaan dana di bulan tersebut
            if ($bulanAngka > 1) {
                // PERBAIKAN: Hitung juga saldo_awal untuk bulan ini
                $penerimaanBulanIniData = ($this->PenerimaanDana)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                    ->whereYear('tanggal_terima', $tahun)
                    ->whereMonth('tanggal_terima', $bulanAngka)
                    ->get();

                $penerimaanBulanIni = $penerimaanBulanIniData->sum(function ($penerimaan) {
                    $total = $penerimaan->jumlah_dana;
                    if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                        $total += $penerimaan->saldo_awal;
                    }

                    return $total;
                });

                $saldoAwalBank += $penerimaanBulanIni;
                Log::info('Penerimaan Dana Bulan Ini:', [
                    'bulan' => $bulan,
                    'penerimaan' => $penerimaanBulanIni,
                ]);
            }

            // --- HITUNG SALDO PAJAK BULAN INI ---
            $pajakSetting = app(RekapPajakSettingService::class);
            if ($pajakSetting->isHidePajakBkpBank()) {
                $saldoPajakBulanIni = 0;
            } else {
                $pajakDiterimaBulanIni = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                    ->where('jenis_transaksi', 'non-tunai')
                    ->where('is_bunga_record', false)
                    ->whereYear('tanggal_transaksi', $tahun)
                    ->whereMonth('tanggal_transaksi', $bulanAngka)
                    ->sum(DB::raw('COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)'));

                $pajakDisetorBulanIni = $this->sumDisetorPajakSplit(
                    $penganggaran_id,
                    static function (Builder $query, string $dateCol) use ($tahun, $bulanAngka): void {
                        $query->whereYear($dateCol, $tahun)
                            ->whereMonth($dateCol, $bulanAngka);
                    },
                    'non-tunai'
                );

                $saldoPajakBulanIni = $pajakDiterimaBulanIni - $pajakDisetorBulanIni;
            }

            // --- HITUNG BELANJA NON TUNAI BULAN INI ---
            $totalBelanjaNonTunaiBulanIni = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('jenis_transaksi', 'non-tunai')
                ->where('is_bunga_record', false)
                ->whereYear('tanggal_transaksi', $tahun)
                ->whereMonth('tanggal_transaksi', $bulanAngka)
                ->sum('total_transaksi_kotor');

            $netPenerbitanCekBulanIni = PenerbitanCek::netForMonth($this->getVariant(), $penganggaran, (int) $tahun, $bulanAngka);

            // Rumus: Saldo Awal + Setor Tunai + Bunga - Penarikan - Pajak Bunga - STS - TRK + Saldo Pajak (Penerimaan - Pengeluaran) - Belanja Non Tunai + Net Penerbitan Cek
            $saldoAkhir = $saldoAwalBank + $totalSetorTunai + $totalBunga - $totalPenarikan - $totalPajakBunga - $totalSts - $totalTrk + $saldoPajakBulanIni - $totalBelanjaNonTunaiBulanIni + $netPenerbitanCekBulanIni;

            Log::info('Perhitungan Saldo Akhir BKP Bank - DIPERBAIKI:', [
                'penganggaran_id' => $penganggaran_id,
                'tahun' => $tahun,
                'bulan' => $bulan,
                'saldo_awal_bank' => $saldoAwalBank,
                'total_setor_tunai' => $totalSetorTunai,
                'total_penarikan' => $totalPenarikan,
                'total_bunga' => $totalBunga,
                'total_pajak_bunga' => $totalPajakBunga,
                'total_sts' => $totalSts,
                'total_trk' => $totalTrk,
                'total_belanja_non_tunai' => $totalBelanjaNonTunaiBulanIni,
                'saldo_akhir_bank' => $saldoAkhir,
            ]);

            return max(0, $saldoAkhir);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoAkhirBkpBank: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Hitung saldo awal BKP Umum berdasarkan saldo akhir BKP Bank bulan sebelumnya - DIPERBAIKI
     */
    public function hitungSaldoAwalBkpUmum($penganggaran_id, $tahun, $bulan)
    {
        try {
            $bulanList = [
                'Januari' => 1,
                'Februari' => 2,
                'Maret' => 3,
                'April' => 4,
                'Mei' => 5,
                'Juni' => 6,
                'Juli' => 7,
                'Agustus' => 8,
                'September' => 9,
                'Oktober' => 10,
                'November' => 11,
                'Desember' => 12,
            ];

            $bulanAngka = $bulanList[ucfirst(strtolower($bulan))] ?? 1;

            Log::info('=== HITUNG SALDO AWAL BKP UMUM ===', [
                'penganggaran_id' => $penganggaran_id,
                'tahun' => $tahun,
                'bulan' => $bulan,
                'bulan_angka' => $bulanAngka,
            ]);

            // Jika bulan Januari, saldo awal adalah 0
            if ($bulanAngka == 1) {
                Log::info('Saldo Awal BKP Umum - Januari = 0');

                return 0;
            }

            // Ambil saldo akhir dari BKP Bank bulan sebelumnya
            $bulanSebelumnyaAngka = $bulanAngka - 1;
            $bulanSebelumnyaNama = array_search($bulanSebelumnyaAngka, $bulanList);

            if (! $bulanSebelumnyaNama) {
                Log::warning('Bulan sebelumnya tidak ditemukan', ['bulan_sebelumnya_angka' => $bulanSebelumnyaAngka]);

                return 0;
            }

            // Hitung saldo akhir BKP Bank bulan sebelumnya
            $saldoAkhirBank = $this->hitungSaldoAkhirBkpBank($penganggaran_id, $tahun, $bulanSebelumnyaNama);

            Log::info('Saldo Awal BKP Umum - Ambil dari BKP Bank bulan sebelumnya:', [
                'penganggaran_id' => $penganggaran_id,
                'tahun' => $tahun,
                'bulan_sekarang' => $bulan,
                'bulan_sebelumnya' => $bulanSebelumnyaNama,
                'saldo_akhir_bank_bulan_sebelumnya' => $saldoAkhirBank,
                'saldo_awal_bkp_umum' => $saldoAkhirBank,
            ]);

            return $saldoAkhirBank;
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoAwalBkpUmum: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Ambil saldo kas dari currentSaldo di tab Pembantu
     */
    public function getSaldoKasFromPembantu($penganggaran_id, $tahun, $bulan, $bulanAngka)
    {
        try {
            // Ambil data penarikan tunai untuk bulan tersebut
            $penarikanTunais = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_penarikan', $bulanAngka)
                ->whereYear('tanggal_penarikan', $tahun)
                ->orderBy('tanggal_penarikan', 'asc')
                ->get();

            $setorTunais = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_setor', $bulanAngka)
                ->whereYear('tanggal_setor', $tahun)
                ->orderBy('tanggal_setor', 'asc')
                ->get();

            $bkuDataTunai = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_transaksi', $bulanAngka)
                ->whereYear('tanggal_transaksi', $tahun)
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'tunai')
                ->with(['kodeKegiatan', 'rekeningBelanja'])
                ->orderBy('tanggal_transaksi', 'asc')
                ->get();

            // Hitung saldo awal tunai (sama seperti di tab Pembantu)
            $saldoAwalTunai = $this->hitungSaldoTunaiSebelumBulan($penganggaran_id, $bulanAngka);

            // Hitung total untuk BKP Pembantu (sama seperti di tab Pembantu)
            $totalPenerimaan = $saldoAwalTunai + $penarikanTunais->sum('jumlah_penarikan');

            // Hitung pajak untuk pembantu (sama seperti di tab Pembantu)
            $pajakSetting = app(RekapPajakSettingService::class);
            $pajakPenerimaan = 0;
            $pajakPengeluaran = 0;
            $pajakDaerahPenerimaan = 0;
            $pajakDaerahPengeluaran = 0;

            if (! $pajakSetting->isHidePajakBkpTunai()) {
                foreach ($bkuDataTunai as $transaksi) {
                    if ($transaksi->total_pajak > 0) {
                        $pajakPenerimaan += $transaksi->total_pajak;
                    }
                    if ($transaksi->total_pajak_daerah > 0) {
                        $pajakDaerahPenerimaan += $transaksi->total_pajak_daerah;
                    }
                }

                $pajakPengeluaran = $this->sumDisetorPajakSplit(
                    $penganggaran_id,
                    static function (Builder $query, string $dateCol) use ($bulanAngka, $tahun): void {
                        $query->whereMonth($dateCol, $bulanAngka)
                            ->whereYear($dateCol, $tahun);
                    },
                    'tunai'
                );
            }

            // Tambahkan SEMUA pajak ke total (sama seperti di tab Pembantu)
            $totalPenerimaan += $pajakPenerimaan + $pajakDaerahPenerimaan;
            $totalPengeluaran = $setorTunais->sum('jumlah_setor')
                + $bkuDataTunai->sum('total_transaksi_kotor')
                + $pajakPengeluaran + $pajakDaerahPengeluaran;

            // CurrentSaldo dari tab Pembantu
            $currentSaldo = $totalPenerimaan - $totalPengeluaran;

            Log::info('Saldo Kas dari Pembantu', [
                'penganggaran_id' => $penganggaran_id,
                'bulan' => $bulan,
                'tahun' => $tahun,
                'saldo_awal_tunai' => $saldoAwalTunai,
                'total_penarikan' => $penarikanTunais->sum('jumlah_penarikan'),
                'total_setor' => $setorTunais->sum('jumlah_setor'),
                'total_belanja_tunai' => $bkuDataTunai->sum('total_transaksi_kotor'),
                'current_saldo' => $currentSaldo,
            ]);

            return max(0, $currentSaldo);
        } catch (\Exception $e) {
            Log::error('Error getSaldoKasFromPembantu: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Ambil total penerimaan dan pengeluaran dari tab Umum - VERSI DIPERBAIKI
     */
    public function getDataFromBkpUmumCalculation($penganggaran_id, $tahun, $bulan, $bulanAngka)
    {
        try {
            // Ambil semua data yang diperlukan
            $penerimaanDanas = ($this->PenerimaanDana)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->orderBy('tanggal_terima', 'asc')
                ->get();

            $penarikanTunais = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_penarikan', $bulanAngka)
                ->whereYear('tanggal_penarikan', $tahun)
                ->get();

            $setorTunais = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_setor', $bulanAngka)
                ->whereYear('tanggal_setor', $tahun)
                ->get();

            // AMBIL DATA STS YANG MASUK BUKU BANK
            $stsRecords = ($this->Sts)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->where('is_bkp', true)
                ->whereMonth('tanggal_bayar', $bulanAngka)
                ->whereYear('tanggal_bayar', $tahun)
                ->get();

            // AMBIL DATA TRK SALDO AWAL
            $trkSaldoAwalAmount = 0;
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);
            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->tanggal_trk_saldo_awal && $penganggaran->jumlah_trk_saldo_awal) {
                $tglTrk = Carbon::parse($penganggaran->tanggal_trk_saldo_awal);
                if ($tglTrk->year == $tahun && $tglTrk->month == $bulanAngka) {
                    $trkSaldoAwalAmount = $penganggaran->jumlah_trk_saldo_awal;
                }
            }

            $bkuData = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_transaksi', $bulanAngka)
                ->whereYear('tanggal_transaksi', $tahun)
                ->where(function ($query) {
                    $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                })
                ->get();

            $bungaRecord = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->whereMonth('tanggal_transaksi', $bulanAngka)
                ->whereYear('tanggal_transaksi', $tahun)
                ->where('is_bunga_record', true)
                ->first();

            // Hitung Saldo Awal (Bank + Tunai + Previous Year Balance)
            $saldoAwal = $this->hitungSaldoAwalBkpUmum($penganggaran_id, $tahun, $bulan);
            $saldoAwalTunai = $this->hitungSaldoTunaiSebelumBulan($penganggaran_id, $bulanAngka);
            $totalSaldoAwal = $saldoAwal + $saldoAwalTunai;

            // Tambahkan Saldo Awal Tahun Lalu dari Penerimaan Dana jika bulan cocok
            foreach ($penerimaanDanas as $pd) {
                if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $pd->sumber_dana) && $pd->saldo_awal > 0) {
                    $tglSaldo = Carbon::parse($pd->tanggal_saldo_awal);
                    if ($tglSaldo->month == $bulanAngka && $tglSaldo->year == $tahun) {
                        $totalSaldoAwal += $pd->saldo_awal;
                    }
                }
            }

            // Hitung Total Penerimaan
            $totalPenerimaan = $totalSaldoAwal;

            // 1. Penerimaan Dana (Bulan Ini)
            $penerimaanBulanIni = $penerimaanDanas->filter(function ($penerimaan) use ($bulanAngka, $tahun) {
                return Carbon::parse($penerimaan->tanggal_terima)->month == $bulanAngka && Carbon::parse($penerimaan->tanggal_terima)->year == $tahun;
            });
            $totalPenerimaan += $penerimaanBulanIni->sum('jumlah_dana');

            // 2. Penarikan Tunai (Masuk Kas Tunai, berpasangan dengan Pengeluaran Bank)
            $totalPenerimaan += $penarikanTunais->sum('jumlah_penarikan');

            // 2b. Setor Tunai (Masuk Rekening Bank, berpasangan dengan Pengeluaran Kas Tunai)
            $totalPenerimaan += $setorTunais->sum('jumlah_setor');

            // 3. Bunga Bank
            $totalPenerimaan += ($bungaRecord ? $bungaRecord->bunga_bank : 0);

            // 4. Pajak (Penerimaan)
            // 5. Pajak (Pengeluaran)
            $pajakPenerimaanTotal = 0;
            $pajakPengeluaranTotal = 0;

            foreach ($bkuData as $transaksi) {
                // Pajak Pusat
                if ($transaksi->total_pajak > 0) {
                    $pajakPenerimaanTotal += $transaksi->total_pajak;
                }

                // Pajak Daerah
                if ($transaksi->total_pajak_daerah > 0) {
                    $pajakPenerimaanTotal += $transaksi->total_pajak_daerah;
                }
            }

            // Ambil data Setor Pajak secara terpisah antara Pajak Pusat (NTPN) dan Pajak Daerah (SSPD/PB1)
            $pajakPengeluaranTotal += $this->sumDisetorPajakSplit(
                $penganggaran_id,
                static function (Builder $query, string $dateCol) use ($bulanAngka, $tahun): void {
                    $query->whereMonth($dateCol, $bulanAngka)
                        ->whereYear($dateCol, $tahun);
                }
            );
            $totalPenerimaan += $pajakPenerimaanTotal;

            // Hitung Total Pengeluaran
            $totalPengeluaran = 0;

            // 1. Belanja
            $totalPengeluaran += $bkuData->sum('total_transaksi_kotor');

            // 2. Setor Tunai
            $totalPengeluaran += $setorTunais->sum('jumlah_setor');

            // 3. STS
            $totalPengeluaran += $stsRecords->sum('jumlah_bayar');

            // 4. TRK Saldo Awal
            $totalPengeluaran += $trkSaldoAwalAmount;

            // 5. Pajak Bunga Bank
            $totalPengeluaran += ($bungaRecord ? $bungaRecord->pajak_bunga_bank : 0);

            // 6. Pajak (Pengeluaran / Setor)
            $totalPengeluaran += $pajakPengeluaranTotal;

            // 7. Penarikan Tunai (Sebagai Pengeluaran Bank)
            $totalPengeluaran += $penarikanTunais->sum('jumlah_penarikan');

            // 8. Penerbitan Cek Tabungan (Kredit -> Penerimaan, Debet -> Pengeluaran sesuai Rekening Koran Bank)
            $penerbitanCekTotals = PenerbitanCek::totalsForMonth($this->getVariant(), $penganggaran, (int) $tahun, $bulanAngka);
            $totalPenerimaan += $penerbitanCekTotals['kredit'];
            $totalPengeluaran += $penerbitanCekTotals['debit'];

            // TAMBAHKAN LOGGING DETAIL
            Log::info('=== DETAIL PERHITUNGAN BKP UMUM (SYNCED) ===', [
                'totalSaldoAwal' => $totalSaldoAwal,
                'totalPenerimaan' => $totalPenerimaan,
                'totalPengeluaran' => $totalPengeluaran,
            ]);

            return [
                'totalSaldoAwal' => $totalSaldoAwal,
                'totalPenerimaan' => $totalPenerimaan,
                'totalPengeluaran' => $totalPengeluaran,
            ];
        } catch (\Exception $e) {
            Log::error('Error getDataFromBkpUmumCalculation: '.$e->getMessage());

            return [
                'totalSaldoAwal' => 0,
                'totalPenerimaan' => 0,
                'totalPengeluaran' => 0,
            ];
        }
    }

    /**
     * Hitung rincian Laporan Penutupan Kas Bulanan (LPKB):
     * - Bagian A: Saldo Awal (A.1), Jumlah Penerimaan bulan berjalan (A.2), Jumlah Pengeluaran (A.3), Saldo Akhir (A.4 = A.1 + A.2 - A.3)
     * - Bagian B: Saldo di Kas Tunai murni (B.1), Saldo di Bank murni (B.2), Pajak Belum Disetorkan (B.3), Saldo Total (B.4 = B.1 + B.2 + B.3)
     *
     * @return array<string, float>
     */
    public function getLaporanPenutupanKasData(int|string $penganggaran_id, int $tahun, string $bulan, int $bulanAngka): array
    {
        $dataUmum = $this->getDataFromBkpUmumCalculation($penganggaran_id, $tahun, $bulan, $bulanAngka);
        $saldoAwal = max(0.0, (float) ($dataUmum['totalSaldoAwal'] ?? 0));
        $totalPenerimaanDenganSaldoAwal = (float) ($dataUmum['totalPenerimaan'] ?? 0);
        $jumlahPenerimaan = max(0.0, $totalPenerimaanDenganSaldoAwal - $saldoAwal);
        $jumlahPengeluaran = max(0.0, (float) ($dataUmum['totalPengeluaran'] ?? 0));
        $saldoAkhir = max(0.0, $saldoAwal + $jumlahPenerimaan - $jumlahPengeluaran);

        $saldoTunaiRaw = max(0.0, (float) $this->getSaldoKasFromPembantu($penganggaran_id, $tahun, $bulan, $bulanAngka));
        $saldoBankRaw = max(0.0, (float) $this->hitungSaldoAkhirBkpBank($penganggaran_id, $tahun, $bulan));

        $endOfMonth = Carbon::create($tahun, $bulanAngka, 1)->endOfMonth()->toDateString();
        $pajakSetting = app(RekapPajakSettingService::class);
        $fk = VariantConfig::penganggaranFk($this->variant);

        $unpaidTaxByType = function (string $jenisTransaksi) use ($penganggaran_id, $fk, $endOfMonth): float {
            $diterima = (float) ($this->BukuKasUmum)::query()
                ->where($fk, $penganggaran_id)
                ->where('jenis_transaksi', $jenisTransaksi)
                ->where(function ($q) {
                    $q->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                })
                ->whereDate('tanggal_transaksi', '<=', $endOfMonth)
                ->sum(DB::raw('COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)'));

            $disetor = $this->sumDisetorPajakSplit(
                $penganggaran_id,
                static function (Builder $query, string $dateCol) use ($endOfMonth): void {
                    $query->whereDate($dateCol, '<=', $endOfMonth);
                },
                $jenisTransaksi
            );

            return max(0.0, $diterima - $disetor);
        };

        $unpaidTaxTunai = $unpaidTaxByType('tunai');
        $unpaidTaxNonTunai = $unpaidTaxByType('non-tunai');
        $pajakBelumDisetor = $unpaidTaxTunai + $unpaidTaxNonTunai;

        $saldoKasTunai = $pajakSetting->isHidePajakBkpTunai()
            ? $saldoTunaiRaw
            : max(0.0, $saldoTunaiRaw - $unpaidTaxTunai);

        $saldoBank = $pajakSetting->isHidePajakBkpBank()
            ? $saldoBankRaw
            : max(0.0, $saldoBankRaw - $unpaidTaxNonTunai);

        $saldoTotal = $saldoKasTunai + $saldoBank + $pajakBelumDisetor;

        return [
            'saldo_awal' => $saldoAwal,
            'jumlah_penerimaan' => $jumlahPenerimaan,
            'jumlah_pengeluaran' => $jumlahPengeluaran,
            'saldo_akhir' => $saldoAkhir,
            'saldo_kas_tunai' => $saldoKasTunai,
            'saldo_bank' => $saldoBank,
            'pajak_belum_disetor' => $pajakBelumDisetor,
            'saldo_total' => $saldoTotal,
        ];
    }

    /**
     * Hitung denominasi uang kertas (selalu tampilkan semua denominasi meskipun saldo 0)
     */
    public function getDenominasiUangKertas($saldoKas)
    {
        $denominasi = [
            100000,
            50000,
            20000,
            10000,
            5000,
            2000,
            1000,
        ];

        $result = [];
        $sisaSaldo = $saldoKas;

        foreach ($denominasi as $nominal) {
            if ($sisaSaldo >= $nominal) {
                $jumlahLembar = floor($sisaSaldo / $nominal);
                $total = $jumlahLembar * $nominal;
                $result[] = [
                    'denominasi' => $nominal,
                    'lembar' => $jumlahLembar,
                    'jumlah' => $total,
                ];
                $sisaSaldo -= $total;
            } else {
                // Tetap tampilkan meskipun 0
                $result[] = [
                    'denominasi' => $nominal,
                    'lembar' => 0,
                    'jumlah' => 0,
                ];
            }
        }

        return $result;
    }

    /**
     * Hitung denominasi uang logam (selalu tampilkan semua denominasi meskipun saldo 0)
     */
    public function getDenominasiUangLogam($sisaUntukLogam = 0)
    {
        $denominasi = [
            1000,
            500,
            200,
            100,
        ];

        $result = [];
        $sisaSaldo = $sisaUntukLogam;

        foreach ($denominasi as $nominal) {
            if ($sisaSaldo >= $nominal) {
                $jumlahKeping = floor($sisaSaldo / $nominal);
                $total = $jumlahKeping * $nominal;
                $result[] = [
                    'denominasi' => $nominal,
                    'keping' => $jumlahKeping,
                    'jumlah' => $total,
                ];
                $sisaSaldo -= $total;
            } else {
                // Selalu tampilkan semua denominasi dengan nilai 0
                $result[] = [
                    'denominasi' => $nominal,
                    'keping' => 0,
                    'jumlah' => 0,
                ];
            }
        }

        return $result;
    }

    /**
     * Hitung total dari array uang kertas
     */
    public function hitungTotalUangKertas($uangKertas)
    {
        return array_sum(array_column($uangKertas, 'jumlah'));
    }

    /**
     * Hitung total dari array uang logam
     */
    public function hitungTotalUangLogam($uangLogam)
    {
        return array_sum(array_column($uangLogam, 'jumlah'));
    }

    /**
     * Hitung saldo bank sampai (atau sebelum) tanggal batas tertentu secara eksak.
     * Digunakan untuk laporan periode dinamis (seperti BOS Daerah) agar penerimaan/transaksi
     * di tanggal berbeda pada bulan yang sama tidak tercampur antar tahap.
     */
    public function hitungSaldoBankSampaiTanggal(int $penganggaran_id, string $tanggalBatas, bool $inclusive = true): float
    {
        try {
            $op = $inclusive ? '<=' : '<';
            $fk = VariantConfig::penganggaranFk($this->variant);

            $penerimaanDanas = ($this->PenerimaanDana)::query()
                ->where($fk, $penganggaran_id)
                ->whereDate('tanggal_terima', $op, $tanggalBatas)
                ->get();

            $totalPenerimaan = (float) $penerimaanDanas->sum(function ($penerimaan) {
                $total = (float) ($penerimaan->jumlah_dana ?? 0);
                if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                    $total += (float) $penerimaan->saldo_awal;
                }

                return $total;
            });

            $totalPenarikan = (float) ($this->PenarikanTunai)::query()
                ->where($fk, $penganggaran_id)
                ->whereDate('tanggal_penarikan', $op, $tanggalBatas)
                ->sum('jumlah_penarikan');

            $totalSetorTunai = (float) ($this->SetorTunai)::query()
                ->where($fk, $penganggaran_id)
                ->whereDate('tanggal_setor', $op, $tanggalBatas)
                ->sum('jumlah_setor');

            $totalBunga = (float) ($this->BukuKasUmum)::query()
                ->where($fk, $penganggaran_id)
                ->where('is_bunga_record', true)
                ->whereDate('tanggal_transaksi', $op, $tanggalBatas)
                ->sum('bunga_bank');

            $totalPajakBunga = (float) ($this->BukuKasUmum)::query()
                ->where($fk, $penganggaran_id)
                ->where('is_bunga_record', true)
                ->whereDate('tanggal_transaksi', $op, $tanggalBatas)
                ->sum('pajak_bunga_bank');

            $totalBelanjaNonTunai = (float) ($this->BukuKasUmum)::query()
                ->where($fk, $penganggaran_id)
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'non-tunai')
                ->whereDate('tanggal_transaksi', $op, $tanggalBatas)
                ->sum('total_transaksi_kotor');

            $totalSts = (float) ($this->Sts)::query()
                ->where($fk, $penganggaran_id)
                ->where('is_bkp', true)
                ->whereDate('tanggal_bayar', $op, $tanggalBatas)
                ->sum('jumlah_bayar');

            $totalTrk = 0.0;
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);
            if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->tanggal_trk_saldo_awal) {
                $tglTrk = Carbon::parse($penganggaran->tanggal_trk_saldo_awal)->format('Y-m-d');
                if ($inclusive ? ($tglTrk <= $tanggalBatas) : ($tglTrk < $tanggalBatas)) {
                    $totalTrk = (float) ($penganggaran->jumlah_trk_saldo_awal ?? 0);
                }
            }

            $saldoPajakNonTunai = $this->hitungSelisihPajakSampaiTanggal(
                $penganggaran_id,
                'non-tunai',
                $tanggalBatas,
                $op,
                app(RekapPajakSettingService::class)->isHidePajakBkpBank()
            );

            $netPenerbitanCek = PenerbitanCek::netUpToDate($this->getVariant(), $penganggaran, $tanggalBatas, $inclusive);

            $saldoBank = $totalPenerimaan
                + $totalSetorTunai
                - $totalPenarikan
                + $totalBunga
                - $totalPajakBunga
                - $totalBelanjaNonTunai
                - $totalSts
                - $totalTrk
                + $saldoPajakNonTunai
                + $netPenerbitanCek;

            return max(0.0, (float) $saldoBank);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoBankSampaiTanggal: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * Hitung saldo tunai sampai (atau sebelum) tanggal batas tertentu secara eksak.
     */
    public function hitungSaldoTunaiSampaiTanggal(int $penganggaran_id, string $tanggalBatas, bool $inclusive = true): float
    {
        try {
            $op = $inclusive ? '<=' : '<';
            $fk = VariantConfig::penganggaranFk($this->variant);

            $totalPenarikan = (float) ($this->PenarikanTunai)::query()
                ->where($fk, $penganggaran_id)
                ->whereDate('tanggal_penarikan', $op, $tanggalBatas)
                ->sum('jumlah_penarikan');

            $totalSetor = (float) ($this->SetorTunai)::query()
                ->where($fk, $penganggaran_id)
                ->whereDate('tanggal_setor', $op, $tanggalBatas)
                ->sum('jumlah_setor');

            $belanjaTunai = (float) ($this->BukuKasUmum)::query()
                ->where($fk, $penganggaran_id)
                ->where('jenis_transaksi', 'tunai')
                ->whereDate('tanggal_transaksi', $op, $tanggalBatas)
                ->sum('total_transaksi_kotor');

            $saldoPajakTunai = $this->hitungSelisihPajakSampaiTanggal(
                $penganggaran_id,
                'tunai',
                $tanggalBatas,
                $op,
                app(RekapPajakSettingService::class)->isHidePajakBkpTunai()
            );

            $saldoTunai = ($totalPenarikan - $totalSetor) - $belanjaTunai + $saldoPajakTunai;

            return max(0.0, (float) $saldoTunai);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoTunaiSampaiTanggal: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * Hitung selisih pajak (diterima - disetor) sampai/sebelum tanggal batas tertentu untuk jenis transaksi tertentu.
     */
    private function hitungSelisihPajakSampaiTanggal(
        int $penganggaran_id,
        string $jenisTransaksi,
        string $tanggalBatas,
        string $op,
        bool $hidePajak
    ): float {
        if ($hidePajak) {
            return 0.0;
        }

        $fk = VariantConfig::penganggaranFk($this->variant);

        $pajakDiterima = (float) ($this->BukuKasUmum)::query()
            ->where($fk, $penganggaran_id)
            ->where('jenis_transaksi', $jenisTransaksi)
            ->where('is_bunga_record', false)
            ->whereDate('tanggal_transaksi', $op, $tanggalBatas)
            ->sum(DB::raw('COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)'));

        $pajakDisetor = $this->sumDisetorPajakSplit(
            $penganggaran_id,
            static function (Builder $query, string $dateCol) use ($op, $tanggalBatas): void {
                $query->whereDate($dateCol, $op, $tanggalBatas);
            },
            $jenisTransaksi
        );

        return $pajakDiterima - $pajakDisetor;
    }

    /**
     * Hitung saldo dana murni gabungan (Tunai + Bank tanpa titipan pajak belum setor) sebelum bulan tertentu.
     */
    public function hitungSaldoDanaMurniSebelumBulan(int $penganggaran_id, int $bulanTarget): float
    {
        if ($bulanTarget <= 1) {
            return 0.0;
        }

        try {
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);

            return $this->calculatePureFundBalance(
                $penganggaran_id,
                $penganggaran,
                static fn ($query, string $dateCol) => $query->whereMonth($dateCol, '<', $bulanTarget),
                static fn (Carbon $trkDate): bool => $trkDate->month < $bulanTarget,
                (float) PenerbitanCek::netBeforeMonth($this->getVariant(), $penganggaran, $bulanTarget),
            );
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoDanaMurniSebelumBulan: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * Hitung saldo dana murni gabungan (Tunai + Bank tanpa titipan pajak belum setor) sampai/sebelum tanggal batas tertentu.
     */
    public function hitungSaldoDanaMurniSampaiTanggal(int $penganggaran_id, string $tanggalBatas, bool $inclusive = true): float
    {
        try {
            $op = $inclusive ? '<=' : '<';
            $penganggaran = ($this->Penganggaran)::query()->find($penganggaran_id);

            return $this->calculatePureFundBalance(
                $penganggaran_id,
                $penganggaran,
                static fn ($query, string $dateCol) => $query->whereDate($dateCol, $op, $tanggalBatas),
                static fn (Carbon $trkDate): bool => $inclusive
                    ? ($trkDate->format('Y-m-d') <= $tanggalBatas)
                    : ($trkDate->format('Y-m-d') < $tanggalBatas),
                (float) PenerbitanCek::netUpToDate($this->getVariant(), $penganggaran, $tanggalBatas, $inclusive),
            );
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoDanaMurniSampaiTanggal: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * Hitung saldo dana murni tanpa menyertakan titipan pajak maupun pemotongan max(0) per kantong Tunai/Bank.
     *
     * @param  callable(Builder<Model>, string): mixed  $applyDateFilter
     * @param  callable(Carbon): bool  $isTrkInScope
     */
    private function calculatePureFundBalance(
        int $penganggaran_id,
        ?Model $penganggaran,
        callable $applyDateFilter,
        callable $isTrkInScope,
        float $netPenerbitanCek,
    ): float {
        $fk = VariantConfig::penganggaranFk($this->variant);

        $penerimaanQuery = ($this->PenerimaanDana)::query()->where($fk, $penganggaran_id);
        $applyDateFilter($penerimaanQuery, 'tanggal_terima');
        $totalPenerimaan = (float) $penerimaanQuery->get()->sum(function ($penerimaan) {
            $total = (float) ($penerimaan->jumlah_dana ?? 0);
            if (VariantConfig::isInitialCarryoverStage($this->getVariant(), $penerimaan->sumber_dana) && $penerimaan->saldo_awal) {
                $total += (float) $penerimaan->saldo_awal;
            }

            return $total;
        });

        $bungaQuery = ($this->BukuKasUmum)::query()
            ->where($fk, $penganggaran_id)
            ->where('is_bunga_record', true);
        $applyDateFilter($bungaQuery, 'tanggal_transaksi');
        $bungaTotals = $bungaQuery
            ->selectRaw('COALESCE(SUM(bunga_bank), 0) as total_bunga, COALESCE(SUM(pajak_bunga_bank), 0) as total_pajak_bunga')
            ->first();
        $totalBunga = (float) ($bungaTotals->total_bunga ?? 0);
        $totalPajakBunga = (float) ($bungaTotals->total_pajak_bunga ?? 0);

        $belanjaQuery = ($this->BukuKasUmum)::query()
            ->where($fk, $penganggaran_id)
            ->where(function ($query) {
                $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
            });
        $applyDateFilter($belanjaQuery, 'tanggal_transaksi');
        $totalBelanja = (float) $belanjaQuery->sum('total_transaksi_kotor');

        $stsQuery = ($this->Sts)::query()
            ->where($fk, $penganggaran_id)
            ->where('is_bkp', true);
        $applyDateFilter($stsQuery, 'tanggal_bayar');
        $totalSts = (float) $stsQuery->sum('jumlah_bayar');

        $totalTrk = 0.0;
        if ($penganggaran && $penganggaran->is_trk_saldo_awal && $penganggaran->tanggal_trk_saldo_awal) {
            $trkDate = Carbon::parse($penganggaran->tanggal_trk_saldo_awal);
            if ($isTrkInScope($trkDate)) {
                $totalTrk = (float) ($penganggaran->jumlah_trk_saldo_awal ?? 0);
            }
        }

        $saldoMurni = $totalPenerimaan
            + $totalBunga
            - $totalPajakBunga
            - $totalBelanja
            - $totalSts
            - $totalTrk
            + $netPenerbitanCek;

        return max(0.0, (float) $saldoMurni);
    }

    /**
     * Hitung total pajak yang sudah disetor (Pajak Pusat + Pajak Daerah secara independen).
     *
     * @param  callable(Builder<Model>, string): void  $applyPeriodFilter
     */
    private function sumDisetorPajakSplit(
        int|string $penganggaran_id,
        callable $applyPeriodFilter,
        ?string $jenisTransaksi = null,
    ): float {
        $pajakSetting = app(RekapPajakSettingService::class);
        $fk = VariantConfig::penganggaranFk($this->variant);

        $baseQuery = function () use ($fk, $penganggaran_id, $jenisTransaksi): Builder {
            $q = ($this->BukuKasUmum)::query()
                ->where($fk, $penganggaran_id)
                ->where(function ($query) {
                    $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                });

            if ($jenisTransaksi !== null) {
                $q->where('jenis_transaksi', $jenisTransaksi);
            }

            return $q;
        };

        $pusatQuery = $baseQuery()
            ->whereNotNull('ntpn')
            ->whereRaw("TRIM(COALESCE(ntpn, '')) != ''");
        $applyPeriodFilter($pusatQuery, $pajakSetting->setorPajakDateColumn());
        $pusatDisetor = (float) $pusatQuery->sum(DB::raw('COALESCE(total_pajak, 0)'));

        $daerahQuery = $baseQuery()
            ->whereNotNull('nomor_bukti_lapor_pajak_daerah')
            ->whereRaw("TRIM(COALESCE(nomor_bukti_lapor_pajak_daerah, '')) != ''");
        $applyPeriodFilter($daerahQuery, $pajakSetting->setorPajakDaerahDateColumn());
        $daerahDisetor = (float) $daerahQuery->sum(DB::raw('COALESCE(total_pajak_daerah, 0)'));

        return $pusatDisetor + $daerahDisetor;
    }
}
