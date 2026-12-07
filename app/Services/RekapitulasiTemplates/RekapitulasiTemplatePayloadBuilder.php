<?php

namespace App\Services\RekapitulasiTemplates;

use App\Config\VariantConfig;
use App\Models\SpjTemplate;
use App\Support\OfficialIdLabel;
use Carbon\Carbon;

class RekapitulasiTemplatePayloadBuilder
{
    /**
     * Petakan dataset hasil RekapitulasiTemplateDataResolver ke payload text + items.
     *
     * @param  array{raw: array<string, mixed>, penganggaran: ?object, sekolah: ?object, meta: array<string, mixed>}  $resolved
     * @param  array<string, string>  $baseSchoolText
     * @param  callable(float|int): string  $formatNumber
     * @param  callable(float|int): string  $formatRupiah
     * @param  callable(float|int): string  $terbilang
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    public function build(
        string $type,
        array $resolved,
        array $baseSchoolText,
        callable $formatNumber,
        callable $formatRupiah,
        callable $terbilang,
    ): array {
        $raw = $resolved['raw'];
        $penganggaran = $resolved['penganggaran'];
        $sekolah = $resolved['sekolah'];
        $meta = $resolved['meta'];

        $commonText = array_merge(
            $baseSchoolText,
            $this->buildCommonText($type, $raw, $penganggaran, $sekolah, $meta),
        );

        return match ($type) {
            SpjTemplate::TYPE_BKP_BANK => $this->buildBkpBank($commonText, $raw, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_BKP_PEMBANTU => $this->buildBkpPembantu($commonText, $raw, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_BKP_UMUM => $this->buildBkpUmum($commonText, $raw, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_BKP_PAJAK => $this->buildBkpPajak($commonText, $raw, $formatNumber, $formatRupiah),
            SpjTemplate::TYPE_ROB => $this->buildRob($commonText, $raw, $formatNumber, $formatRupiah),
            SpjTemplate::TYPE_REG => $this->buildReg($commonText, $raw, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_BA => $this->buildBa($commonText, $raw, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_LPKB => $this->buildLpkb($commonText, $raw, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_REALISASI => $this->buildRealisasi($commonText, $raw, $penganggaran, $meta, $formatNumber, $formatRupiah),
            SpjTemplate::TYPE_REK_REALISASI => $this->buildRekRealisasi($commonText, $raw, $meta, $formatNumber, $formatRupiah, $terbilang),
            SpjTemplate::TYPE_BHP, SpjTemplate::TYPE_BHM => $this->buildBhpBhm($commonText, $raw, $meta, $formatNumber, $formatRupiah, $terbilang),
            default => ['text' => $commonText, 'items' => []],
        };
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $meta
     * @return array<string, string>
     */
    private function buildCommonText(string $type, array $raw, ?object $penganggaran, ?object $sekolah, array $meta): array
    {
        $variant = (string) ($meta['variant'] ?? VariantConfig::REGULER);
        $sumberDana = VariantConfig::title($variant);
        $tahun = (string) ($meta['tahun'] ?? date('Y'));
        $bulanLabel = $this->formatBulanLabel($type, $meta);
        $periodeLabel = $this->formatPeriodeLabel($type, $bulanLabel, $tahun, $meta);

        $tanggalCetak = (string) ($meta['tanggal_cetak'] ?? '');
        if ($tanggalCetak === '') {
            $tanggalCetak = $this->resolveDefaultTanggalCetak($type, $raw, $meta);
        }

        return [
            'tahun_anggaran' => $tahun,
            'sumber_dana' => $sumberDana,
            'sumber_dana_upper' => strtoupper($sumberDana),
            'bulan' => $bulanLabel,
            'bulan_upper' => strtoupper($bulanLabel),
            'periode_label' => $periodeLabel,
            'tanggal_cetak' => $tanggalCetak,
            'mode_bku' => strtoupper((string) ($meta['bku_mode'] ?? 'sikas')),
            'kepala_sekolah' => (string) ($penganggaran?->kepala_sekolah ?? $sekolah?->kepala_sekolah ?? $sekolah?->nama_kepala_sekolah ?? '-'),
            'label_nip_kepala_sekolah' => $labelNipKs = OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null),
            'nip_kepala_sekolah' => $nipKs = (string) ($penganggaran?->nip_kepala_sekolah ?? $sekolah?->nip_kepala_sekolah ?? '-'),
            'nip_kepala_sekolah_lengkap' => OfficialIdLabel::format($labelNipKs, $nipKs),
            'bendahara' => (string) ($penganggaran?->bendahara ?? $sekolah?->nama_bendahara ?? '-'),
            'label_nip_bendahara' => $labelNipBend = OfficialIdLabel::normalize($penganggaran?->jenis_nip_bendahara ?? null),
            'nip_bendahara' => $nipBend = (string) ($penganggaran?->nip_bendahara ?? $sekolah?->nip_bendahara ?? '-'),
            'nip_bendahara_lengkap' => OfficialIdLabel::format($labelNipBend, $nipBend),
            'komite' => (string) ($penganggaran?->komite ?? '-'),
        ];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildBkpBank(array $common, array $raw, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $rawItems = is_array($raw['items'] ?? null) ? $raw['items'] : [];

        $saldoAwal = (float) ($d['saldo_awal'] ?? 0);
        $totalPenerimaanDana = (float) ($d['total_penerimaan_dana'] ?? 0);
        $totalSetorTunai = (float) ($d['total_setor_tunai'] ?? 0);
        $totalPenarikan = (float) ($d['total_penarikan'] ?? 0);
        $totalBelanjaNonTunai = (float) ($d['total_belanja_non_tunai'] ?? 0);
        $bungaBank = (float) ($d['total_bunga'] ?? 0);
        $pajakBunga = (float) ($d['total_pajak'] ?? 0);
        $totalPenerimaan = (float) ($d['total_penerimaan'] ?? 0);
        $totalPengeluaran = (float) ($d['total_pengeluaran'] ?? 0);
        $saldoAkhir = (float) ($d['saldo_akhir'] ?? 0);

        $items = $this->buildRunningLedgerRows($rawItems, $saldoAwal, $fmt, $rp, true, 'Saldo Awal Bulan');

        $text = array_merge($common, [
            'saldo_awal' => $fmt($saldoAwal),
            'saldo_awal_rupiah' => $rp($saldoAwal),
            'total_penerimaan_dana' => $fmt($totalPenerimaanDana),
            'total_penerimaan_dana_rupiah' => $rp($totalPenerimaanDana),
            'total_setor_tunai' => $fmt($totalSetorTunai),
            'total_setor_tunai_rupiah' => $rp($totalSetorTunai),
            'total_penarikan' => $fmt($totalPenarikan),
            'total_penarikan_rupiah' => $rp($totalPenarikan),
            'total_belanja_non_tunai' => $fmt($totalBelanjaNonTunai),
            'total_belanja_non_tunai_rupiah' => $rp($totalBelanjaNonTunai),
            'bunga_bank' => $fmt($bungaBank),
            'bunga_bank_rupiah' => $rp($bungaBank),
            'pajak_bunga' => $fmt($pajakBunga),
            'pajak_bunga_rupiah' => $rp($pajakBunga),
            'total_penerimaan' => $fmt($totalPenerimaan),
            'total_penerimaan_rupiah' => $rp($totalPenerimaan),
            'total_pengeluaran' => $fmt($totalPengeluaran),
            'total_pengeluaran_rupiah' => $rp($totalPengeluaran),
            'saldo_akhir' => $fmt($saldoAkhir),
            'saldo_akhir_rupiah' => $rp($saldoAkhir),
            'terbilang_saldo_akhir' => $terbilang($saldoAkhir),
            'jumlah_transaksi' => (string) count($items),
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildBkpPembantu(array $common, array $raw, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $rawItems = is_array($raw['items'] ?? null) ? $raw['items'] : [];

        $saldoAwal = (float) ($d['saldoAwalTunai'] ?? $d['saldo_awal'] ?? 0);
        $totalPenarikan = (float) ($d['totalPenarikan'] ?? $d['total_penarikan'] ?? 0);
        $totalPenerimaan = (float) ($d['totalPenerimaan'] ?? $d['total_penerimaan'] ?? 0);
        $totalPengeluaran = (float) ($d['totalPengeluaran'] ?? $d['total_pengeluaran'] ?? 0);
        $saldoAkhir = (float) ($d['currentSaldo'] ?? $d['saldo_akhir'] ?? 0);

        $uraianSaldoAwal = (string) ($d['uraianSaldoAwalTunai'] ?? $d['uraian_saldo_awal_tunai'] ?? 'Saldo Awal Tunai');
        $items = $this->buildRunningLedgerRows($rawItems, $saldoAwal, $fmt, $rp, true, $uraianSaldoAwal);

        $text = array_merge($common, [
            'saldo_awal' => $fmt($saldoAwal),
            'saldo_awal_rupiah' => $rp($saldoAwal),
            'total_penarikan' => $fmt($totalPenarikan),
            'total_penarikan_rupiah' => $rp($totalPenarikan),
            'total_penerimaan' => $fmt($totalPenerimaan),
            'total_penerimaan_rupiah' => $rp($totalPenerimaan),
            'total_pengeluaran' => $fmt($totalPengeluaran),
            'total_pengeluaran_rupiah' => $rp($totalPengeluaran),
            'saldo_akhir' => $fmt($saldoAkhir),
            'saldo_akhir_rupiah' => $rp($saldoAkhir),
            'terbilang_saldo_akhir' => $terbilang($saldoAkhir),
            'jumlah_transaksi' => (string) count($items),
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildBkpUmum(array $common, array $raw, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $rawItems = is_array($raw['items'] ?? null) ? $raw['items'] : [];

        $saldoAwalBank = (float) ($d['saldo_awal_bank'] ?? $d['saldo_awal'] ?? 0);
        $saldoAwalTunai = (float) ($d['saldo_awal_tunai'] ?? 0);
        $saldoAwal = (float) ($d['saldo_awal'] ?? ($saldoAwalBank + $saldoAwalTunai));
        $totalPenerimaan = (float) ($d['total_penerimaan'] ?? 0);
        $totalPengeluaran = (float) ($d['total_pengeluaran'] ?? 0);
        $saldoAkhir = (float) ($d['saldo_akhir'] ?? 0);
        $saldoBank = (float) ($d['saldo_bank'] ?? 0);
        $saldoTunai = (float) ($d['saldo_tunai'] ?? 0);

        $uraianBank = (string) ($d['uraian_saldo_awal_bank'] ?? 'Saldo Bank');
        $uraianTunai = (string) ($d['uraian_saldo_awal_tunai'] ?? 'Saldo Tunai');
        $tglSaldoAwal = $this->formatDateCell($d['tanggal_saldo_awal'] ?? '');

        $openingRunning = $saldoAwalBank + $saldoAwalTunai;
        $items = [
            [
                'item_no' => '1',
                'item_tanggal' => $tglSaldoAwal,
                'item_kode_kegiatan' => '',
                'item_kode_rekening' => '',
                'item_no_bukti' => '',
                'item_uraian' => $uraianBank,
                'item_penerimaan' => $fmt($saldoAwalBank),
                'item_penerimaan_rupiah' => $rp($saldoAwalBank),
                'item_pengeluaran' => $fmt(0),
                'item_pengeluaran_rupiah' => $rp(0),
                'item_saldo' => $fmt($saldoAwalBank),
                'item_saldo_rupiah' => $rp($saldoAwalBank),
            ],
            [
                'item_no' => '2',
                'item_tanggal' => $tglSaldoAwal,
                'item_kode_kegiatan' => '',
                'item_kode_rekening' => '',
                'item_no_bukti' => '',
                'item_uraian' => $uraianTunai,
                'item_penerimaan' => $fmt($saldoAwalTunai),
                'item_penerimaan_rupiah' => $rp($saldoAwalTunai),
                'item_pengeluaran' => $fmt(0),
                'item_pengeluaran_rupiah' => $rp(0),
                'item_saldo' => $fmt($openingRunning),
                'item_saldo_rupiah' => $rp($openingRunning),
            ],
        ];

        $txItems = $this->buildRunningLedgerRows($rawItems, $openingRunning, $fmt, $rp, false, '');
        $no = 3;
        foreach ($txItems as $txItem) {
            $txItem['item_no'] = (string) $no++;
            $items[] = $txItem;
        }

        $text = array_merge($common, [
            'saldo_awal' => $fmt($saldoAwal),
            'saldo_awal_rupiah' => $rp($saldoAwal),
            'saldo_awal_bank' => $fmt($saldoAwalBank),
            'saldo_awal_bank_rupiah' => $rp($saldoAwalBank),
            'saldo_awal_tunai' => $fmt($saldoAwalTunai),
            'saldo_awal_tunai_rupiah' => $rp($saldoAwalTunai),
            'total_penerimaan' => $fmt($totalPenerimaan),
            'total_penerimaan_rupiah' => $rp($totalPenerimaan),
            'total_pengeluaran' => $fmt($totalPengeluaran),
            'total_pengeluaran_rupiah' => $rp($totalPengeluaran),
            'saldo_akhir' => $fmt($saldoAkhir),
            'saldo_akhir_rupiah' => $rp($saldoAkhir),
            'saldo_bank' => $fmt($saldoBank),
            'saldo_bank_rupiah' => $rp($saldoBank),
            'saldo_tunai' => $fmt($saldoTunai),
            'saldo_tunai_rupiah' => $rp($saldoTunai),
            'terbilang_saldo_akhir' => $terbilang($saldoAkhir),
            'jumlah_transaksi' => (string) count($items),
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildBkpPajak(array $common, array $raw, callable $fmt, callable $rp): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $totals = is_array($d['total_pajak'] ?? null) ? $d['total_pajak'] : [];
        $rawItems = is_array($raw['items'] ?? null) ? $raw['items'] : [];

        $saldoAwal = (float) ($d['saldo_awal'] ?? 0);
        $totalPenerimaan = (float) ($d['total_penerimaan'] ?? 0);
        $totalPengeluaran = (float) ($d['total_pengeluaran'] ?? 0);
        $saldoAkhir = (float) ($d['saldo_akhir'] ?? 0);
        $ppn = (float) ($totals['ppn'] ?? 0);
        $pph21 = (float) ($totals['pph21'] ?? 0);
        $pph22 = (float) ($totals['pph22'] ?? 0);
        $pph23 = (float) ($totals['pph23'] ?? 0);
        $pb1 = (float) ($totals['pb1'] ?? 0);

        $items = [];
        $no = 1;
        $running = $saldoAwal;
        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rowPpn = (float) ($row['ppn'] ?? 0);
            $rowPph21 = (float) ($row['pph21'] ?? 0);
            $rowPph22 = (float) ($row['pph22'] ?? 0);
            $rowPph23 = (float) ($row['pph23'] ?? 0);
            $rowPb1 = (float) ($row['pb1'] ?? $row['pajak_daerah'] ?? 0);
            $penerimaan = (float) ($row['penerimaan'] ?? ($rowPpn + $rowPph21 + $rowPph22 + $rowPph23 + $rowPb1));
            $pengeluaran = (float) ($row['pengeluaran'] ?? 0);
            if (isset($row['saldo'])) {
                $running = (float) $row['saldo'];
            } else {
                $running += $penerimaan - $pengeluaran;
            }

            $items[] = [
                'item_no' => (string) $no++,
                'item_tanggal' => $this->formatDateCell($row['tanggal'] ?? ''),
                'item_kode_kegiatan' => (string) ($row['kode_kegiatan'] ?? '-'),
                'item_kode_rekening' => (string) ($row['kode_rekening'] ?? '-'),
                'item_no_bukti' => (string) ($row['no_bukti'] ?? '-'),
                'item_uraian' => (string) ($row['uraian'] ?? '-'),
                'item_ppn' => $fmt($rowPpn),
                'item_ppn_rupiah' => $rp($rowPpn),
                'item_pph21' => $fmt($rowPph21),
                'item_pph21_rupiah' => $rp($rowPph21),
                'item_pph22' => $fmt($rowPph22),
                'item_pph22_rupiah' => $rp($rowPph22),
                'item_pph23' => $fmt($rowPph23),
                'item_pph23_rupiah' => $rp($rowPph23),
                'item_pajak_daerah' => $fmt($rowPb1),
                'item_pajak_daerah_rupiah' => $rp($rowPb1),
                'item_penerimaan' => $fmt($penerimaan),
                'item_penerimaan_rupiah' => $rp($penerimaan),
                'item_pengeluaran' => $fmt($pengeluaran),
                'item_pengeluaran_rupiah' => $rp($pengeluaran),
                'item_saldo' => $fmt($running),
                'item_saldo_rupiah' => $rp($running),
            ];
        }

        $text = array_merge($common, [
            'saldo_awal' => $fmt($saldoAwal),
            'saldo_awal_rupiah' => $rp($saldoAwal),
            'total_ppn' => $fmt($ppn),
            'total_ppn_rupiah' => $rp($ppn),
            'total_pph21' => $fmt($pph21),
            'total_pph21_rupiah' => $rp($pph21),
            'total_pph22' => $fmt($pph22),
            'total_pph22_rupiah' => $rp($pph22),
            'total_pph23' => $fmt($pph23),
            'total_pph23_rupiah' => $rp($pph23),
            'total_pajak_daerah' => $fmt($pb1),
            'total_pajak_daerah_rupiah' => $rp($pb1),
            'total_penerimaan' => $fmt($totalPenerimaan),
            'total_penerimaan_rupiah' => $rp($totalPenerimaan),
            'total_pengeluaran' => $fmt($totalPengeluaran),
            'total_pengeluaran_rupiah' => $rp($totalPengeluaran),
            'saldo_akhir' => $fmt($saldoAkhir),
            'saldo_akhir_rupiah' => $rp($saldoAkhir),
            'jumlah_transaksi' => (string) count($items),
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildRob(array $common, array $raw, callable $fmt, callable $rp): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $robGroups = is_array($raw['rob_data'] ?? null) ? $raw['rob_data'] : [];

        $saldoAwal = (float) ($d['saldo_awal'] ?? 0);
        $totalRealisasi = (float) ($d['total_realisasi'] ?? 0);
        $sisaAnggaran = (float) ($d['sisa_anggaran'] ?? ($saldoAwal - $totalRealisasi));

        $items = [];
        $trxCount = 0;
        $no = 1;
        foreach ($robGroups as $group) {
            if (! is_array($group)) {
                continue;
            }
            $kode = (string) ($group['kode'] ?? '-');
            $namaRek = (string) ($group['nama_rekening'] ?? '-');
            $groupTotal = (float) ($group['total_realisasi'] ?? 0);

            $items[] = [
                'item_no' => '',
                'item_jenis_baris' => 'Header',
                'item_kode_rekening' => $kode,
                'item_nama_rekening' => $namaRek,
                'item_tanggal' => '',
                'item_no_bukti' => '',
                'item_uraian' => trim($kode.' - '.$namaRek),
                'item_realisasi' => '',
                'item_realisasi_rupiah' => '',
                'item_jumlah' => '',
                'item_jumlah_rupiah' => '',
            ];

            $groupTrx = is_array($group['transaksi'] ?? null) ? $group['transaksi'] : [];
            $groupRunning = 0.0;
            foreach ($groupTrx as $trx) {
                if (! is_array($trx)) {
                    continue;
                }
                $trxCount++;
                $realisasi = (float) ($trx['realisasi'] ?? 0);
                $groupRunning += $realisasi;
                $jumlah = isset($trx['jumlah']) ? (float) $trx['jumlah'] : $groupRunning;

                $items[] = [
                    'item_no' => (string) $no++,
                    'item_jenis_baris' => 'Transaksi',
                    'item_kode_rekening' => $kode,
                    'item_nama_rekening' => $namaRek,
                    'item_tanggal' => $this->formatDateCell($trx['tanggal'] ?? ''),
                    'item_no_bukti' => (string) ($trx['no_bukti'] ?? '-'),
                    'item_uraian' => (string) ($trx['uraian'] ?? '-'),
                    'item_realisasi' => $fmt($realisasi),
                    'item_realisasi_rupiah' => $rp($realisasi),
                    'item_jumlah' => $fmt($jumlah),
                    'item_jumlah_rupiah' => $rp($jumlah),
                ];
            }

            $items[] = [
                'item_no' => '',
                'item_jenis_baris' => 'Subtotal',
                'item_kode_rekening' => $kode,
                'item_nama_rekening' => $namaRek,
                'item_tanggal' => '',
                'item_no_bukti' => '',
                'item_uraian' => 'Jumlah '.$namaRek,
                'item_realisasi' => $fmt($groupTotal),
                'item_realisasi_rupiah' => $rp($groupTotal),
                'item_jumlah' => $fmt($groupTotal),
                'item_jumlah_rupiah' => $rp($groupTotal),
            ];
        }

        $text = array_merge($common, [
            'saldo_awal' => $fmt($saldoAwal),
            'saldo_awal_rupiah' => $rp($saldoAwal),
            'total_realisasi' => $fmt($totalRealisasi),
            'total_realisasi_rupiah' => $rp($totalRealisasi),
            'sisa_anggaran' => $fmt($sisaAnggaran),
            'sisa_anggaran_rupiah' => $rp($sisaAnggaran),
            'jumlah_rekening' => (string) count($robGroups),
            'jumlah_transaksi' => (string) $trxCount,
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildReg(array $common, array $raw, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];

        $penerimaan = (float) ($d['totalPenerimaan'] ?? 0);
        $pengeluaran = (float) ($d['totalPengeluaran'] ?? 0);
        $saldoBuku = (float) ($d['saldoBuku'] ?? 0);
        $saldoKas = (float) ($d['saldoKas'] ?? 0);
        $saldoBank = (float) ($d['saldoBank'] ?? 0);
        $totalKertas = (float) ($d['totalUangKertas'] ?? 0);
        $totalLogam = (float) ($d['totalUangLogam'] ?? 0);
        $totalKasFisik = (float) ($d['saldoAkhirBuku'] ?? ($totalKertas + $totalLogam + $saldoBank));
        $selisih = (float) ($d['perbedaan'] ?? ($saldoBuku - $totalKasFisik));

        [$denomText, $denomItems] = $this->buildDenominasiPayload(
            is_array($d['uangKertas'] ?? null) ? $d['uangKertas'] : [],
            is_array($d['uangLogam'] ?? null) ? $d['uangLogam'] : [],
            $fmt,
            $rp
        );

        $text = array_merge($common, $denomText, [
            'tanggal_penutupan' => (string) ($d['tanggalPenutupan'] ?? $common['tanggal_cetak']),
            'tanggal_penutupan_lalu' => (string) ($d['tanggalPenutupanLalu'] ?? '-'),
            'nama_pemegang_kas' => (string) ($d['namaBendahara'] ?? $common['bendahara']),
            'jumlah_penerimaan' => $fmt($penerimaan),
            'jumlah_penerimaan_rupiah' => $rp($penerimaan),
            'jumlah_pengeluaran' => $fmt($pengeluaran),
            'jumlah_pengeluaran_rupiah' => $rp($pengeluaran),
            'saldo_buku' => $fmt($saldoBuku),
            'saldo_buku_rupiah' => $rp($saldoBuku),
            'saldo_kas' => $fmt($saldoKas),
            'saldo_kas_rupiah' => $rp($saldoKas),
            'saldo_bank' => $fmt($saldoBank),
            'saldo_bank_rupiah' => $rp($saldoBank),
            'total_uang_kertas' => $fmt($totalKertas),
            'total_uang_kertas_rupiah' => $rp($totalKertas),
            'total_uang_logam' => $fmt($totalLogam),
            'total_uang_logam_rupiah' => $rp($totalLogam),
            'total_kas_fisik' => $fmt($totalKasFisik),
            'total_kas_fisik_rupiah' => $rp($totalKasFisik),
            'selisih_kas' => $fmt($selisih),
            'selisih_kas_rupiah' => $rp($selisih),
            'penjelasan_selisih' => (string) ($d['penjelasanPerbedaan'] ?? '-'),
            'terbilang_saldo_buku' => $terbilang($saldoBuku),
            'terbilang_saldo_kas' => $terbilang($saldoKas),
        ]);

        return ['text' => $text, 'items' => $denomItems];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildBa(array $common, array $raw, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];

        $saldoBuku = (float) ($d['saldoBuku'] ?? 0);
        $totalKertas = (float) ($d['totalUangKertas'] ?? 0);
        $totalLogam = (float) ($d['totalUangLogam'] ?? 0);
        $uangTunai = (float) ($d['totalUangKertasLogam'] ?? ($totalKertas + $totalLogam));
        $saldoBank = (float) ($d['saldoBank'] ?? 0);
        $totalKas = (float) ($d['totalKas'] ?? ($uangTunai + $saldoBank));
        $selisih = (float) ($d['perbedaan'] ?? ($saldoBuku - $totalKas));

        [$denomText, $denomItems] = $this->buildDenominasiPayload(
            is_array($d['uangKertas'] ?? null) ? $d['uangKertas'] : [],
            is_array($d['uangLogam'] ?? null) ? $d['uangLogam'] : [],
            $fmt,
            $rp
        );

        $text = array_merge($common, $denomText, [
            'hari_penutupan' => (string) ($d['namaHariAkhirBulan'] ?? '-'),
            'tanggal_penutupan' => (string) ($d['tanggalPenutupan'] ?? $d['formatTanggalAkhirBulan'] ?? $common['tanggal_cetak']),
            'tanggal_pemeriksaan' => (string) ($d['tanggalPemeriksaan'] ?? $common['tanggal_cetak']),
            'sk_kepala_sekolah' => (string) ($d['skKepsek'] ?? '-'),
            'tanggal_sk_kepala_sekolah' => (string) ($d['tanggalSkKepsek'] ?? '-'),
            'sk_bendahara' => (string) ($d['skBendahara'] ?? '-'),
            'tanggal_sk_bendahara' => (string) ($d['tanggalSkBendahara'] ?? '-'),
            'saldo_buku' => $fmt($saldoBuku),
            'saldo_buku_rupiah' => $rp($saldoBuku),
            'uang_tunai' => $fmt($uangTunai),
            'uang_tunai_rupiah' => $rp($uangTunai),
            'total_uang_kertas' => $fmt($totalKertas),
            'total_uang_kertas_rupiah' => $rp($totalKertas),
            'total_uang_logam' => $fmt($totalLogam),
            'total_uang_logam_rupiah' => $rp($totalLogam),
            'saldo_bank' => $fmt($saldoBank),
            'saldo_bank_rupiah' => $rp($saldoBank),
            'total_kas_fisik' => $fmt($totalKas),
            'total_kas_fisik_rupiah' => $rp($totalKas),
            'selisih_kas' => $fmt($selisih),
            'selisih_kas_rupiah' => $rp($selisih),
            'penjelasan_selisih' => (string) ($d['penjelasanPerbedaan'] ?? '-'),
            'terbilang_saldo_buku' => $terbilang($saldoBuku),
            'terbilang_total_kas' => $terbilang($totalKas),
        ]);

        return ['text' => $text, 'items' => $denomItems];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildLpkb(array $common, array $raw, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];

        $saldoAwal = (float) ($d['saldo_awal'] ?? 0);
        $jumlahPenerimaan = (float) ($d['jumlah_penerimaan'] ?? 0);
        $jumlahPengeluaran = (float) ($d['jumlah_pengeluaran'] ?? 0);
        $saldoAkhir = (float) ($d['saldo_akhir'] ?? 0);
        $saldoKasTunai = (float) ($d['saldo_kas_tunai'] ?? 0);
        $saldoBank = (float) ($d['saldo_bank'] ?? 0);
        $pajakBelumDisetor = (float) ($d['pajak_belum_disetor'] ?? 0);
        $saldoTotal = (float) ($d['saldo_total'] ?? ($saldoKasTunai + $saldoBank + $pajakBelumDisetor));

        $fmtDashZero = static fn (float $v): string => ((int) round($v)) === 0 ? '-' : $fmt($v);

        $text = array_merge($common, [
            'nomor_surat' => (string) ($d['nomor_surat'] ?? '-'),
            'bulan_romawi' => (string) ($d['bulan_romawi'] ?? 'I'),
            'tahap_teks' => (string) ($d['tahap_teks'] ?? 'Tahap Satu'),
            'tahap_romawi' => (string) ($d['tahap_romawi'] ?? 'I'),
            'nama_dana_bendahara' => (string) ($d['nama_dana_bendahara'] ?? $common['sumber_dana']),
            'tanggal_awal_bulan' => (string) ($d['tanggal_awal_bulan'] ?? '-'),
            'tanggal_akhir_bulan' => (string) ($d['tanggal_akhir_bulan'] ?? '-'),
            'tanggal_penutupan' => (string) ($d['tanggal_penutupan'] ?? $common['tanggal_cetak']),
            'teks_pembuka' => (string) ($d['teks_pembuka'] ?? ''),
            'saldo_awal' => $fmt($saldoAwal),
            'saldo_awal_rupiah' => $rp($saldoAwal),
            'jumlah_penerimaan' => $fmt($jumlahPenerimaan),
            'jumlah_penerimaan_rupiah' => $rp($jumlahPenerimaan),
            'jumlah_pengeluaran' => $fmt($jumlahPengeluaran),
            'jumlah_pengeluaran_rupiah' => $rp($jumlahPengeluaran),
            'saldo_akhir' => $fmt($saldoAkhir),
            'saldo_akhir_rupiah' => $rp($saldoAkhir),
            'terbilang_saldo_akhir' => $terbilang($saldoAkhir),
            'saldo_kas_tunai' => $fmtDashZero($saldoKasTunai),
            'saldo_kas_tunai_rupiah' => $rp($saldoKasTunai),
            'saldo_bank' => $fmtDashZero($saldoBank),
            'saldo_bank_rupiah' => $rp($saldoBank),
            'pajak_belum_disetor' => $fmtDashZero($pajakBelumDisetor),
            'pajak_belum_disetor_rupiah' => $rp($pajakBelumDisetor),
            'saldo_total' => $fmt($saldoTotal),
            'saldo_total_rupiah' => $rp($saldoTotal),
            'terbilang_saldo_total' => $terbilang($saldoTotal),
        ]);

        return ['text' => $text, 'items' => []];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $meta
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildRealisasi(array $common, array $raw, ?object $penganggaran, array $meta, callable $fmt, callable $rp): array
    {
        $periodeInfo = is_array($raw['periode_info'] ?? null) ? $raw['periode_info'] : [];
        $ringkasan = is_array($raw['ringkasan_keuangan'] ?? null) ? $raw['ringkasan_keuangan'] : [];
        $komponenBos = is_array($raw['komponen_bos'] ?? null) ? $raw['komponen_bos'] : [];
        $realisasiPerKomponen = is_array($raw['realisasi_per_komponen'] ?? null) ? $raw['realisasi_per_komponen'] : [];
        $realisasiRows = is_array($raw['realisasi_data'] ?? null) ? $raw['realisasi_data'] : [];

        $pagu = (float) ($penganggaran?->pagu_anggaran ?? 0);
        $saldoSebelumnya = (float) ($ringkasan['saldo_periode_sebelumnya'] ?? 0);
        $totalPenerimaan = (float) ($ringkasan['total_penerimaan_periode_ini'] ?? ($raw['dana_tersedia'] ?? 0));
        $totalPenggunaan = (float) ($ringkasan['total_penggunaan_periode_ini'] ?? ($raw['total_realisasi'] ?? 0));
        $akhirSaldo = (float) ($ringkasan['akhir_saldo_periode_ini'] ?? ($saldoSebelumnya + $totalPenerimaan - $totalPenggunaan));

        $jenisLabel = match (strtolower((string) ($meta['jenis_laporan'] ?? 'bulanan'))) {
            'tahunan' => 'Tahunan',
            'tahap' => 'Tahapan',
            default => 'Bulanan',
        };

        $text = array_merge($common, [
            'jenis_laporan_label' => $jenisLabel,
            'tanggal_awal_periode' => (string) ($periodeInfo['tanggal_awal'] ?? '-'),
            'tanggal_akhir_periode' => (string) ($periodeInfo['tanggal_akhir'] ?? '-'),
            'pagu_anggaran' => $fmt($pagu),
            'pagu_anggaran_rupiah' => $rp($pagu),
            'saldo_periode_sebelumnya' => $fmt($saldoSebelumnya),
            'saldo_periode_sebelumnya_rupiah' => $rp($saldoSebelumnya),
            'total_penerimaan' => $fmt($totalPenerimaan),
            'total_penerimaan_rupiah' => $rp($totalPenerimaan),
            'total_penggunaan' => $fmt($totalPenggunaan),
            'total_penggunaan_rupiah' => $rp($totalPenggunaan),
            'akhir_saldo' => $fmt($akhirSaldo),
            'akhir_saldo_rupiah' => $rp($akhirSaldo),
        ]);

        $komponenKeys = array_keys($komponenBos);
        for ($i = 1; $i <= 12; $i++) {
            $kKey = $komponenKeys[$i - 1] ?? $i;
            $val = (float) ($realisasiPerKomponen[$kKey] ?? 0);
            $text["nama_komponen_{$i}"] = (string) ($komponenBos[$kKey] ?? "Komponen {$i}");
            $text["total_komponen_{$i}"] = $fmt($val);
            $text["total_komponen_{$i}_rupiah"] = $rp($val);
        }

        $items = [];
        foreach ($realisasiRows as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $rowKomponen = is_array($row['realisasi_komponen'] ?? null) ? $row['realisasi_komponen'] : [];
            $totalKegiatan = (float) ($row['total_kegiatan'] ?? 0);
            $mapped = [
                'item_no' => (string) ($row['no_urut'] ?? ($idx + 1)),
                'item_program_kegiatan' => (string) ($row['program_kegiatan'] ?? '-'),
                'item_jumlah' => $fmt($totalKegiatan),
                'item_jumlah_rupiah' => $rp($totalKegiatan),
            ];
            for ($i = 1; $i <= 12; $i++) {
                $kKey = $komponenKeys[$i - 1] ?? $i;
                $mapped["item_komponen_{$i}"] = $fmt((float) ($rowKomponen[$kKey] ?? 0));
            }
            $items[] = $mapped;
        }

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $meta
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildRekRealisasi(array $common, array $raw, array $meta, callable $fmt, callable $rp, callable $terbilang): array
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $r = is_array($d['realisasi'] ?? null) ? $d['realisasi'] : [];

        $pakaiHabis = (float) ($r['pakai_habis'] ?? 0);
        $barangJasa = (float) ($r['barang_jasa'] ?? 0);
        $modalPeralatan = (float) ($r['modal_peralatan'] ?? 0);
        $modalAsetLain = (float) ($r['modal_aset_lain'] ?? 0);
        $total = (float) ($r['total'] ?? ($pakaiHabis + $barangJasa + $modalPeralatan + $modalAsetLain));

        $pct = static function (float $val, float $sum): string {
            if ($sum <= 0) {
                return '0,00%';
            }

            return number_format(($val / $sum) * 100, 2, ',', '.').'%';
        };

        $items = [
            [
                'item_no' => '1',
                'item_kategori' => 'Belanja Bahan Pakai Habis',
                'item_kode_kelompok' => '5.1.02.01',
                'item_realisasi' => $fmt($pakaiHabis),
                'item_realisasi_rupiah' => $rp($pakaiHabis),
                'item_persentase' => $pct($pakaiHabis, $total),
            ],
            [
                'item_no' => '2',
                'item_kategori' => 'Belanja Barang dan Jasa',
                'item_kode_kelompok' => '5.1.02.02 - 5.1.02.04',
                'item_realisasi' => $fmt($barangJasa),
                'item_realisasi_rupiah' => $rp($barangJasa),
                'item_persentase' => $pct($barangJasa, $total),
            ],
            [
                'item_no' => '3',
                'item_kategori' => 'Belanja Modal Peralatan dan Mesin',
                'item_kode_kelompok' => '5.2.02',
                'item_realisasi' => $fmt($modalPeralatan),
                'item_realisasi_rupiah' => $rp($modalPeralatan),
                'item_persentase' => $pct($modalPeralatan, $total),
            ],
            [
                'item_no' => '4',
                'item_kategori' => 'Belanja Modal Aset Tetap Lainnya',
                'item_kode_kelompok' => '5.2.05',
                'item_realisasi' => $fmt($modalAsetLain),
                'item_realisasi_rupiah' => $rp($modalAsetLain),
                'item_persentase' => $pct($modalAsetLain, $total),
            ],
        ];

        $text = array_merge($common, [
            'fase_label' => (string) ($meta['fase'] ?? 'Tahunan'),
            'pakai_habis' => $fmt($pakaiHabis),
            'pakai_habis_rupiah' => $rp($pakaiHabis),
            'barang_jasa' => $fmt($barangJasa),
            'barang_jasa_rupiah' => $rp($barangJasa),
            'modal_peralatan' => $fmt($modalPeralatan),
            'modal_peralatan_rupiah' => $rp($modalPeralatan),
            'modal_aset_lain' => $fmt($modalAsetLain),
            'modal_aset_lain_rupiah' => $rp($modalAsetLain),
            'total_realisasi' => $fmt($total),
            'total_realisasi_rupiah' => $rp($total),
            'terbilang_total_realisasi' => $terbilang($total),
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $meta
     * @return array{text: array<string, string>, items: array<int, array<string, string>>}
     */
    private function buildBhpBhm(array $common, array $raw, array $meta, callable $fmt, callable $rp, callable $terbilang): array
    {
        $rows = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $periodeInfo = is_array($raw['periode_info'] ?? null) ? $raw['periode_info'] : [];

        $items = [];
        $totalNilai = 0.0;
        $totalVolume = 0.0;
        $no = 1;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $vol = (float) ($row['volume'] ?? 0);
            $harga = (float) ($row['harga_satuan'] ?? 0);
            $jumlah = (float) ($row['jumlah'] ?? ($vol * $harga));
            $totalNilai += $jumlah;
            $totalVolume += $vol;

            $items[] = [
                'item_no' => (string) $no++,
                'item_tanggal' => $this->formatDateCell($row['tanggal'] ?? ''),
                'item_kode_kegiatan' => (string) ($row['kode_kegiatan'] ?? '-'),
                'item_kode_rekening' => (string) ($row['kode_rekening'] ?? '-'),
                'item_no_bukti' => (string) ($row['no_bukti'] ?? '-'),
                'item_uraian' => (string) ($row['uraian'] ?? '-'),
                'item_volume' => rtrim(rtrim(number_format($vol, 2, ',', '.'), '0'), ','),
                'item_satuan' => (string) ($row['satuan'] ?? '-'),
                'item_harga_satuan' => $fmt($harga),
                'item_harga_satuan_rupiah' => $rp($harga),
                'item_jumlah' => $fmt($jumlah),
                'item_jumlah_rupiah' => $rp($jumlah),
            ];
        }

        $jenisLabel = match (strtolower((string) ($meta['jenis_laporan'] ?? 'bulanan'))) {
            'tahunan' => 'Tahunan',
            'tahap' => 'Tahapan',
            default => 'Bulanan',
        };

        $text = array_merge($common, [
            'jenis_laporan_label' => $jenisLabel,
            'tanggal_awal_periode' => (string) ($periodeInfo['tanggal_awal'] ?? '-'),
            'tanggal_akhir_periode' => (string) ($periodeInfo['tanggal_akhir'] ?? '-'),
            'jumlah_item' => (string) count($items),
            'total_volume' => rtrim(rtrim(number_format($totalVolume, 2, ',', '.'), '0'), ','),
            'total_nilai' => $fmt($totalNilai),
            'total_nilai_rupiah' => $rp($totalNilai),
            'terbilang_total_nilai' => $terbilang($totalNilai),
        ]);

        return ['text' => $text, 'items' => $items];
    }

    /**
     * @param  array<int, mixed>  $rawItems
     * @return array<int, array<string, string>>
     */
    private function buildRunningLedgerRows(
        array $rawItems,
        float $saldoAwal,
        callable $fmt,
        callable $rp,
        bool $prependSaldoAwalRow,
        string $saldoAwalLabel,
    ): array {
        $items = [];
        $running = $saldoAwal;
        $no = 1;

        if ($prependSaldoAwalRow) {
            $items[] = [
                'item_no' => (string) $no++,
                'item_tanggal' => '',
                'item_kode_kegiatan' => '',
                'item_kode_rekening' => '',
                'item_no_bukti' => '',
                'item_uraian' => $saldoAwalLabel,
                'item_penerimaan' => $fmt($saldoAwal),
                'item_penerimaan_rupiah' => $rp($saldoAwal),
                'item_pengeluaran' => $fmt(0),
                'item_pengeluaran_rupiah' => $rp(0),
                'item_saldo' => $fmt($running),
                'item_saldo_rupiah' => $rp($running),
            ];
        }

        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $penerimaan = (float) ($row['penerimaan'] ?? 0);
            $pengeluaran = (float) ($row['pengeluaran'] ?? 0);
            if (isset($row['saldo']) && is_numeric($row['saldo'])) {
                $running = (float) $row['saldo'];
            } else {
                $running += $penerimaan - $pengeluaran;
            }

            $items[] = [
                'item_no' => (string) $no++,
                'item_tanggal' => $this->formatDateCell($row['tanggal'] ?? ''),
                'item_kode_kegiatan' => (string) ($row['kode_kegiatan'] ?? ''),
                'item_kode_rekening' => (string) ($row['kode_rekening'] ?? ''),
                'item_no_bukti' => (string) ($row['no_bukti'] ?? ''),
                'item_uraian' => (string) ($row['uraian'] ?? '-'),
                'item_penerimaan' => $fmt($penerimaan),
                'item_penerimaan_rupiah' => $rp($penerimaan),
                'item_pengeluaran' => $fmt($pengeluaran),
                'item_pengeluaran_rupiah' => $rp($pengeluaran),
                'item_saldo' => $fmt($running),
                'item_saldo_rupiah' => $rp($running),
            ];
        }

        return $items;
    }

    /**
     * @param  array<int, mixed>  $uangKertas
     * @param  array<int, mixed>  $uangLogam
     * @return array{0: array<string, string>, 1: array<int, array<string, string>>}
     */
    private function buildDenominasiPayload(array $uangKertas, array $uangLogam, callable $fmt, callable $rp): array
    {
        $text = [];
        $items = [];
        $no = 1;

        $kertasByDenom = [];
        foreach ($uangKertas as $row) {
            if (is_array($row) && isset($row['denominasi'])) {
                $kertasByDenom[(int) $row['denominasi']] = $row;
            }
        }
        foreach ([100000, 50000, 20000, 10000, 5000, 2000, 1000] as $nom) {
            $row = $kertasByDenom[$nom] ?? ['lembar' => 0, 'jumlah' => 0];
            $lembar = (int) ($row['lembar'] ?? 0);
            $jumlah = (float) ($row['jumlah'] ?? 0);
            $text["kertas_{$nom}_lembar"] = (string) $lembar;
            $text["kertas_{$nom}_jumlah"] = $fmt($jumlah);
            $text["kertas_{$nom}_jumlah_rupiah"] = $rp($jumlah);

            $items[] = [
                'item_no' => (string) $no++,
                'item_jenis_uang' => 'Uang Kertas',
                'item_pecahan' => $fmt($nom),
                'item_pecahan_rupiah' => $rp($nom),
                'item_satuan' => 'Lembar',
                'item_jumlah_satuan' => (string) $lembar,
                'item_nilai' => $fmt($jumlah),
                'item_nilai_rupiah' => $rp($jumlah),
            ];
        }

        $logamByDenom = [];
        foreach ($uangLogam as $row) {
            if (is_array($row) && isset($row['denominasi'])) {
                $logamByDenom[(int) $row['denominasi']] = $row;
            }
        }
        foreach ([1000, 500, 200, 100] as $nom) {
            $row = $logamByDenom[$nom] ?? ['keping' => 0, 'jumlah' => 0];
            $keping = (int) ($row['keping'] ?? 0);
            $jumlah = (float) ($row['jumlah'] ?? 0);
            $text["logam_{$nom}_keping"] = (string) $keping;
            $text["logam_{$nom}_jumlah"] = $fmt($jumlah);
            $text["logam_{$nom}_jumlah_rupiah"] = $rp($jumlah);

            $items[] = [
                'item_no' => (string) $no++,
                'item_jenis_uang' => 'Uang Logam',
                'item_pecahan' => $fmt($nom),
                'item_pecahan_rupiah' => $rp($nom),
                'item_satuan' => 'Keping',
                'item_jumlah_satuan' => (string) $keping,
                'item_nilai' => $fmt($jumlah),
                'item_nilai_rupiah' => $rp($jumlah),
            ];
        }

        return [$text, $items];
    }

    private function formatDateCell(mixed $rawDate): string
    {
        if ($rawDate === null || $rawDate === '') {
            return '';
        }

        $str = trim((string) $rawDate);
        if ($str === '' || $str === '-') {
            return $str;
        }

        if (preg_match('/^\d{2}[-\/]\d{2}[-\/]\d{4}$/', $str)) {
            return $str;
        }

        try {
            return Carbon::parse($str)->format('d-m-Y');
        } catch (\Throwable) {
            return $str;
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function formatBulanLabel(string $type, array $meta): string
    {
        if ($type === SpjTemplate::TYPE_REK_REALISASI) {
            return (string) ($meta['fase'] ?? 'Tahunan');
        }

        if (in_array($type, [SpjTemplate::TYPE_REALISASI, SpjTemplate::TYPE_BHP, SpjTemplate::TYPE_BHM], true)) {
            $jenis = strtolower((string) ($meta['jenis_laporan'] ?? 'bulanan'));
            if ($jenis === 'tahunan') {
                return 'Tahunan';
            }

            return ucwords(strtolower((string) ($meta['periode'] ?? $meta['bulan'] ?? 'Januari')));
        }

        return ucwords(strtolower((string) ($meta['bulan'] ?? 'Januari')));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function formatPeriodeLabel(string $type, string $bulanLabel, string $tahun, array $meta): string
    {
        if ($type === SpjTemplate::TYPE_REK_REALISASI) {
            return trim($bulanLabel.' Tahun Anggaran '.$tahun);
        }

        if (in_array($type, [SpjTemplate::TYPE_REALISASI, SpjTemplate::TYPE_BHP, SpjTemplate::TYPE_BHM], true)) {
            $jenis = strtolower((string) ($meta['jenis_laporan'] ?? 'bulanan'));
            if ($jenis === 'tahunan') {
                return 'Tahun Anggaran '.$tahun;
            }
            if ($jenis === 'tahap') {
                return $bulanLabel.' Tahun Anggaran '.$tahun;
            }
        }

        return 'Bulan '.$bulanLabel.' Tahun Anggaran '.$tahun;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $meta
     */
    private function resolveDefaultTanggalCetak(string $type, array $raw, array $meta): string
    {
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        foreach (['tanggal_penutupan', 'tanggalPenutupan', 'tanggalPemeriksaan', 'tanggal_tutup'] as $key) {
            if (! empty($d[$key]) && is_string($d[$key])) {
                $val = trim($d[$key]);
                if (preg_match('/^\d{4}-\d{2}-\d{2}/', $val)) {
                    try {
                        return Carbon::parse($val)->locale('id')->translatedFormat('d F Y');
                    } catch (\Throwable) {
                        // fallback below
                    }
                }

                return $val;
            }
        }

        $tahun = (int) ($meta['tahun'] ?? date('Y'));
        $bulanMap = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];
        $bulanKey = strtolower((string) ($meta['bulan'] ?? $meta['periode'] ?? 'desember'));
        $bulanNum = $bulanMap[$bulanKey] ?? ($bulanKey === 'tahap 1' ? 6 : 12);

        return Carbon::create($tahun, $bulanNum, 1)->endOfMonth()->locale('id')->translatedFormat('d F Y');
    }
}
