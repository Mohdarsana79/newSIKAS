<?php

namespace App\Services\RekapitulasiTemplates;

use App\Models\SpjTemplate;

class RekapitulasiTemplateCatalog
{
    /**
     * Daftar kunci variabel baris tabel dinamis (`item_*`) per jenis dokumen Rekapitulasi.
     *
     * @return array<int, string>
     */
    public static function itemTableKeysForType(string $type): array
    {
        return match ($type) {
            SpjTemplate::TYPE_BKP_BANK,
            SpjTemplate::TYPE_BKP_PEMBANTU,
            SpjTemplate::TYPE_BKP_UMUM => [
                'item_no',
                'item_tanggal',
                'item_kode_kegiatan',
                'item_kode_rekening',
                'item_no_bukti',
                'item_uraian',
                'item_penerimaan',
                'item_penerimaan_rupiah',
                'item_pengeluaran',
                'item_pengeluaran_rupiah',
                'item_saldo',
                'item_saldo_rupiah',
            ],
            SpjTemplate::TYPE_BKP_PAJAK => [
                'item_no',
                'item_tanggal',
                'item_kode_kegiatan',
                'item_kode_rekening',
                'item_no_bukti',
                'item_uraian',
                'item_ppn',
                'item_ppn_rupiah',
                'item_pph21',
                'item_pph21_rupiah',
                'item_pph22',
                'item_pph22_rupiah',
                'item_pph23',
                'item_pph23_rupiah',
                'item_pajak_daerah',
                'item_pajak_daerah_rupiah',
                'item_penerimaan',
                'item_penerimaan_rupiah',
                'item_pengeluaran',
                'item_pengeluaran_rupiah',
                'item_saldo',
                'item_saldo_rupiah',
            ],
            SpjTemplate::TYPE_ROB => [
                'item_no',
                'item_jenis_baris',
                'item_kode_rekening',
                'item_nama_rekening',
                'item_tanggal',
                'item_no_bukti',
                'item_uraian',
                'item_realisasi',
                'item_realisasi_rupiah',
                'item_jumlah',
                'item_jumlah_rupiah',
            ],
            SpjTemplate::TYPE_REG,
            SpjTemplate::TYPE_BA => [
                'item_no',
                'item_jenis_uang',
                'item_pecahan',
                'item_pecahan_rupiah',
                'item_satuan',
                'item_jumlah_satuan',
                'item_nilai',
                'item_nilai_rupiah',
            ],
            SpjTemplate::TYPE_REALISASI => [
                'item_no',
                'item_program_kegiatan',
                'item_komponen_1',
                'item_komponen_2',
                'item_komponen_3',
                'item_komponen_4',
                'item_komponen_5',
                'item_komponen_6',
                'item_komponen_7',
                'item_komponen_8',
                'item_komponen_9',
                'item_komponen_10',
                'item_komponen_11',
                'item_komponen_12',
                'item_jumlah',
                'item_jumlah_rupiah',
            ],
            SpjTemplate::TYPE_REK_REALISASI => [
                'item_no',
                'item_kategori',
                'item_kode_kelompok',
                'item_realisasi',
                'item_realisasi_rupiah',
                'item_persentase',
            ],
            SpjTemplate::TYPE_BHP,
            SpjTemplate::TYPE_BHM => [
                'item_no',
                'item_tanggal',
                'item_kode_kegiatan',
                'item_kode_rekening',
                'item_no_bukti',
                'item_uraian',
                'item_volume',
                'item_satuan',
                'item_harga_satuan',
                'item_harga_satuan_rupiah',
                'item_jumlah',
                'item_jumlah_rupiah',
            ],
            default => [],
        };
    }

    /**
     * Katalog variabel lengkap per jenis dokumen Rekapitulasi untuk ditampilkan pada UI modal Kelola Template.
     *
     * @param  array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}  $schoolGroup
     * @param  array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}  $imageGroup
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    public static function catalogForType(string $type, array $schoolGroup, array $imageGroup): array
    {
        $commonPeriodGroup = self::commonPeriodAndSignersGroup();

        return match ($type) {
            SpjTemplate::TYPE_BKP_BANK => [
                $schoolGroup,
                $commonPeriodGroup,
                self::bkpBankSummaryGroup(),
                self::bkpStandardTableGroup('Baris Transaksi BKP Bank'),
                $imageGroup,
            ],
            SpjTemplate::TYPE_BKP_PEMBANTU => [
                $schoolGroup,
                $commonPeriodGroup,
                self::bkpPembantuSummaryGroup(),
                self::bkpStandardTableGroup('Baris Transaksi BKP Pembantu Tunai'),
                $imageGroup,
            ],
            SpjTemplate::TYPE_BKP_UMUM => [
                $schoolGroup,
                $commonPeriodGroup,
                self::bkpUmumSummaryGroup(),
                self::bkpStandardTableGroup('Baris Transaksi BKP Umum'),
                $imageGroup,
            ],
            SpjTemplate::TYPE_BKP_PAJAK => [
                $schoolGroup,
                $commonPeriodGroup,
                self::bkpPajakSummaryGroup(),
                self::bkpPajakTableGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_ROB => [
                $schoolGroup,
                $commonPeriodGroup,
                self::robSummaryGroup(),
                self::robTableGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_REG => [
                $schoolGroup,
                $commonPeriodGroup,
                self::regSummaryGroup(),
                self::denominasiScalarGroup(),
                self::denominasiTableGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_BA => [
                $schoolGroup,
                $commonPeriodGroup,
                self::baSummaryGroup(),
                self::denominasiScalarGroup(),
                self::denominasiTableGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_LPKB => [
                $schoolGroup,
                $commonPeriodGroup,
                self::lpkbSummaryGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_REALISASI => [
                $schoolGroup,
                $commonPeriodGroup,
                self::realisasiSummaryGroup(),
                self::realisasiTableGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_REK_REALISASI => [
                $schoolGroup,
                $commonPeriodGroup,
                self::rekRealisasiSummaryGroup(),
                self::rekRealisasiTableGroup(),
                $imageGroup,
            ],
            SpjTemplate::TYPE_BHP => [
                $schoolGroup,
                $commonPeriodGroup,
                self::bhpBhmSummaryGroup('BHP (Barang Habis Pakai)'),
                self::bhpBhmTableGroup('Baris Rincian Barang Habis Pakai (BHP)'),
                $imageGroup,
            ],
            SpjTemplate::TYPE_BHM => [
                $schoolGroup,
                $commonPeriodGroup,
                self::bhpBhmSummaryGroup('BHM (Barang Harta Modal)'),
                self::bhpBhmTableGroup('Baris Rincian Barang Harta Modal (BHM)'),
                $imageGroup,
            ],
            default => [],
        };
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function commonPeriodAndSignersGroup(): array
    {
        return [
            'group' => 'Periode, Sumber Dana & Penanggung Jawab',
            'type' => 'text',
            'description' => 'Tag umum periode laporan, sumber dana, dan pejabat penanda tangan.',
            'items' => [
                self::item('tahun_anggaran', 'Tahun Anggaran', '2025'),
                self::item('sumber_dana', 'Nama Sumber Dana', 'BOSP Reguler'),
                self::item('sumber_dana_upper', 'Nama Sumber Dana (KAPITAL)', 'BOSP REGULER'),
                self::item('bulan', 'Nama Bulan / Periode', 'Desember'),
                self::item('bulan_upper', 'Nama Bulan / Periode (KAPITAL)', 'DESEMBER'),
                self::item('periode_label', 'Label Periode Lengkap', 'Bulan Desember Tahun Anggaran 2025'),
                self::item('tanggal_cetak', 'Tanggal Cetak / Penutupan', '31 Desember 2025'),
                self::item('mode_bku', 'Mode Data BKU', 'SIKAS'),
                self::item('kepala_sekolah', 'Nama Kepala Sekolah', 'Drs. Ahmad Yani, M.Pd'),
                self::item('label_nip_kepala_sekolah', 'Jenis Identitas KS (NIP/NIY/NUPTK)', 'NIP'),
                self::item('nip_kepala_sekolah', 'Nomor NIP/NIY/NUPTK Kepala Sekolah', '197001011995011001'),
                self::item('nip_kepala_sekolah_lengkap', 'Label + Nomor Identitas KS', 'NIP. 197001011995011001'),
                self::item('bendahara', 'Nama Bendahara', 'Siti Aminah, S.Pd'),
                self::item('label_nip_bendahara', 'Jenis Identitas Bendahara (NIP/NIY/NUPTK)', 'NIP'),
                self::item('nip_bendahara', 'Nomor NIP/NIY/NUPTK Bendahara', '198502022010012002'),
                self::item('nip_bendahara_lengkap', 'Label + Nomor Identitas Bendahara', 'NIP. 198502022010012002'),
                self::item('komite', 'Nama Ketua Komite', 'H. Budi Santoso'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bkpBankSummaryGroup(): array
    {
        return [
            'group' => 'Ringkasan BKP Bank',
            'type' => 'text',
            'description' => 'Total saldo awal, penerimaan, pengeluaran, dan saldo akhir Buku Pembantu Bank.',
            'items' => [
                self::item('saldo_awal', 'Saldo Awal Bank (Angka)', '12.500.000'),
                self::item('saldo_awal_rupiah', 'Saldo Awal Bank (Rp)', 'Rp 12.500.000'),
                self::item('total_penerimaan_dana', 'Total Penerimaan Dana Salur', '50.000.000'),
                self::item('total_penerimaan_dana_rupiah', 'Total Penerimaan Dana Salur (Rp)', 'Rp 50.000.000'),
                self::item('total_setor_tunai', 'Total Setor Tunai ke Bank', '1.500.000'),
                self::item('total_setor_tunai_rupiah', 'Total Setor Tunai ke Bank (Rp)', 'Rp 1.500.000'),
                self::item('total_penarikan', 'Total Penarikan Tunai', '15.000.000'),
                self::item('total_penarikan_rupiah', 'Total Penarikan Tunai (Rp)', 'Rp 15.000.000'),
                self::item('total_belanja_non_tunai', 'Total Belanja Non-Tunai', '32.000.000'),
                self::item('total_belanja_non_tunai_rupiah', 'Total Belanja Non-Tunai (Rp)', 'Rp 32.000.000'),
                self::item('bunga_bank', 'Bunga Bank / Jasa Giro', '15.000'),
                self::item('bunga_bank_rupiah', 'Bunga Bank (Rp)', 'Rp 15.000'),
                self::item('pajak_bunga', 'Pajak Bunga / Admin Bank', '3.000'),
                self::item('pajak_bunga_rupiah', 'Pajak Bunga (Rp)', 'Rp 3.000'),
                self::item('total_penerimaan', 'Jumlah Penerimaan Bank (Debit)', '64.015.000'),
                self::item('total_penerimaan_rupiah', 'Jumlah Penerimaan Bank (Rp)', 'Rp 64.015.000'),
                self::item('total_pengeluaran', 'Jumlah Pengeluaran Bank (Kredit)', '47.003.000'),
                self::item('total_pengeluaran_rupiah', 'Jumlah Pengeluaran Bank (Rp)', 'Rp 47.003.000'),
                self::item('saldo_akhir', 'Saldo Akhir Bank (Angka)', '17.012.000'),
                self::item('saldo_akhir_rupiah', 'Saldo Akhir Bank (Rp)', 'Rp 17.012.000'),
                self::item('terbilang_saldo_akhir', 'Terbilang Saldo Akhir', 'Tujuh Belas Juta Dua Belas Ribu Rupiah'),
                self::item('jumlah_transaksi', 'Jumlah Baris Transaksi', '18'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bkpPembantuSummaryGroup(): array
    {
        return [
            'group' => 'Ringkasan BKP Pembantu Tunai',
            'type' => 'text',
            'description' => 'Total saldo awal tunai, penarikan/penerimaan, pengeluaran tunai, dan saldo akhir.',
            'items' => [
                self::item('saldo_awal', 'Saldo Awal Tunai (Angka)', '500.000'),
                self::item('saldo_awal_rupiah', 'Saldo Awal Tunai (Rp)', 'Rp 500.000'),
                self::item('total_penarikan', 'Total Penarikan Tunai', '15.000.000'),
                self::item('total_penarikan_rupiah', 'Total Penarikan Tunai (Rp)', 'Rp 15.000.000'),
                self::item('total_penerimaan', 'Jumlah Penerimaan Tunai (Debit)', '15.500.000'),
                self::item('total_penerimaan_rupiah', 'Jumlah Penerimaan Tunai (Rp)', 'Rp 15.500.000'),
                self::item('total_pengeluaran', 'Jumlah Pengeluaran Tunai (Kredit)', '15.250.000'),
                self::item('total_pengeluaran_rupiah', 'Jumlah Pengeluaran Tunai (Rp)', 'Rp 15.250.000'),
                self::item('saldo_akhir', 'Saldo Akhir Tunai (Angka)', '250.000'),
                self::item('saldo_akhir_rupiah', 'Saldo Akhir Tunai (Rp)', 'Rp 250.000'),
                self::item('terbilang_saldo_akhir', 'Terbilang Saldo Akhir Tunai', 'Dua Ratus Lima Puluh Ribu Rupiah'),
                self::item('jumlah_transaksi', 'Jumlah Baris Transaksi', '24'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bkpUmumSummaryGroup(): array
    {
        return [
            'group' => 'Ringkasan BKP Umum (BKU)',
            'type' => 'text',
            'description' => 'Ringkasan saldo awal, total debit/kredit, saldo akhir BKU, saldo bank, dan saldo tunai.',
            'items' => [
                self::item('saldo_awal', 'Saldo Awal BKU (Angka)', '13.000.000'),
                self::item('saldo_awal_rupiah', 'Saldo Awal BKU (Rp)', 'Rp 13.000.000'),
                self::item('total_penerimaan', 'Jumlah Penerimaan BKU (Debit)', '79.515.000'),
                self::item('total_penerimaan_rupiah', 'Jumlah Penerimaan BKU (Rp)', 'Rp 79.515.000'),
                self::item('total_pengeluaran', 'Jumlah Pengeluaran BKU (Kredit)', '62.253.000'),
                self::item('total_pengeluaran_rupiah', 'Jumlah Pengeluaran BKU (Rp)', 'Rp 62.253.000'),
                self::item('saldo_akhir', 'Saldo Akhir BKU (Angka)', '17.262.000'),
                self::item('saldo_akhir_rupiah', 'Saldo Akhir BKU (Rp)', 'Rp 17.262.000'),
                self::item('saldo_bank', 'Saldo Kas di Bank (Angka)', '17.012.000'),
                self::item('saldo_bank_rupiah', 'Saldo Kas di Bank (Rp)', 'Rp 17.012.000'),
                self::item('saldo_tunai', 'Saldo Kas Tunai (Angka)', '250.000'),
                self::item('saldo_tunai_rupiah', 'Saldo Kas Tunai (Rp)', 'Rp 250.000'),
                self::item('terbilang_saldo_akhir', 'Terbilang Saldo Akhir BKU', 'Tujuh Belas Juta Dua Ratus Enam Puluh Dua Ribu Rupiah'),
                self::item('jumlah_transaksi', 'Jumlah Baris Transaksi', '42'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bkpStandardTableGroup(string $groupTitle): array
    {
        return [
            'group' => $groupTitle,
            'type' => 'table',
            'description' => 'Letakkan seluruh tag dalam 1 baris tabel Word — sistem otomatis menggandakan baris untuk setiap transaksi.',
            'items' => [
                self::item('item_no', 'Nomor Urut Baris', '1'),
                self::item('item_tanggal', 'Tanggal Transaksi', '15-12-2025'),
                self::item('item_kode_kegiatan', 'Kode Kegiatan', '03.03.19'),
                self::item('item_kode_rekening', 'Kode Rekening', '5.1.02.01.01.0024'),
                self::item('item_no_bukti', 'Nomor Bukti / BPU / NTPN', 'BNU01'),
                self::item('item_uraian', 'Uraian Transaksi', 'Belanja ATK Bulan Desember'),
                self::item('item_penerimaan', 'Penerimaan / Debit (Angka)', '0'),
                self::item('item_penerimaan_rupiah', 'Penerimaan / Debit (Rp)', 'Rp 0'),
                self::item('item_pengeluaran', 'Pengeluaran / Kredit (Angka)', '1.250.000'),
                self::item('item_pengeluaran_rupiah', 'Pengeluaran / Kredit (Rp)', 'Rp 1.250.000'),
                self::item('item_saldo', 'Saldo Berjalan (Angka)', '15.762.000'),
                self::item('item_saldo_rupiah', 'Saldo Berjalan (Rp)', 'Rp 15.762.000'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bkpPajakSummaryGroup(): array
    {
        return [
            'group' => 'Ringkasan BKP Pajak',
            'type' => 'text',
            'description' => 'Rekap pemungutan, penyetoran, dan saldo akhir per jenis pajak.',
            'items' => [
                self::item('saldo_awal', 'Saldo Awal Pajak (Angka)', '0'),
                self::item('saldo_awal_rupiah', 'Saldo Awal Pajak (Rp)', 'Rp 0'),
                self::item('total_ppn', 'Total PPN', '1.100.000'),
                self::item('total_ppn_rupiah', 'Total PPN (Rp)', 'Rp 1.100.000'),
                self::item('total_pph21', 'Total PPh 21', '250.000'),
                self::item('total_pph21_rupiah', 'Total PPh 21 (Rp)', 'Rp 250.000'),
                self::item('total_pph22', 'Total PPh 22', '150.000'),
                self::item('total_pph22_rupiah', 'Total PPh 22 (Rp)', 'Rp 150.000'),
                self::item('total_pph23', 'Total PPh 23', '80.000'),
                self::item('total_pph23_rupiah', 'Total PPh 23 (Rp)', 'Rp 80.000'),
                self::item('total_pajak_daerah', 'Total Pajak Daerah (PB1/Resto)', '200.000'),
                self::item('total_pajak_daerah_rupiah', 'Total Pajak Daerah (Rp)', 'Rp 200.000'),
                self::item('total_penerimaan', 'Jumlah Pemungutan Pajak', '1.780.000'),
                self::item('total_penerimaan_rupiah', 'Jumlah Pemungutan Pajak (Rp)', 'Rp 1.780.000'),
                self::item('total_pengeluaran', 'Jumlah Penyetoran Pajak', '1.780.000'),
                self::item('total_pengeluaran_rupiah', 'Jumlah Penyetoran Pajak (Rp)', 'Rp 1.780.000'),
                self::item('saldo_akhir', 'Saldo Akhir Pajak', '0'),
                self::item('saldo_akhir_rupiah', 'Saldo Akhir Pajak (Rp)', 'Rp 0'),
                self::item('jumlah_transaksi', 'Jumlah Baris Pajak', '14'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bkpPajakTableGroup(): array
    {
        return [
            'group' => 'Baris Transaksi BKP Pajak',
            'type' => 'table',
            'description' => 'Letakkan seluruh tag dalam 1 baris tabel Word untuk daftar pungut & setor pajak.',
            'items' => [
                self::item('item_no', 'Nomor Urut', '1'),
                self::item('item_tanggal', 'Tanggal', '18-12-2025'),
                self::item('item_kode_kegiatan', 'Kode Kegiatan', '03.03.19'),
                self::item('item_kode_rekening', 'Kode Rekening', '5.1.02.01.01.0024'),
                self::item('item_no_bukti', 'No. Bukti / NTPN', 'BNU01'),
                self::item('item_uraian', 'Uraian Pajak', 'Terima PPN 11% Pembelian Kertas'),
                self::item('item_ppn', 'PPN (Angka)', '110.000'),
                self::item('item_ppn_rupiah', 'PPN (Rp)', 'Rp 110.000'),
                self::item('item_pph21', 'PPh 21 (Angka)', '0'),
                self::item('item_pph21_rupiah', 'PPh 21 (Rp)', 'Rp 0'),
                self::item('item_pph22', 'PPh 22 (Angka)', '0'),
                self::item('item_pph22_rupiah', 'PPh 22 (Rp)', 'Rp 0'),
                self::item('item_pph23', 'PPh 23 (Angka)', '0'),
                self::item('item_pph23_rupiah', 'PPh 23 (Rp)', 'Rp 0'),
                self::item('item_pajak_daerah', 'Pajak Daerah / PB1 (Angka)', '0'),
                self::item('item_pajak_daerah_rupiah', 'Pajak Daerah / PB1 (Rp)', 'Rp 0'),
                self::item('item_penerimaan', 'Penerimaan / Pungut (Angka)', '110.000'),
                self::item('item_penerimaan_rupiah', 'Penerimaan / Pungut (Rp)', 'Rp 110.000'),
                self::item('item_pengeluaran', 'Pengeluaran / Setor (Angka)', '0'),
                self::item('item_pengeluaran_rupiah', 'Pengeluaran / Setor (Rp)', 'Rp 0'),
                self::item('item_saldo', 'Saldo Pajak (Angka)', '110.000'),
                self::item('item_saldo_rupiah', 'Saldo Pajak (Rp)', 'Rp 110.000'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function robSummaryGroup(): array
    {
        return [
            'group' => 'Ringkasan ROB (Rincian Objek Belanja)',
            'type' => 'text',
            'description' => 'Saldo awal, total realisasi belanja bulan berjalan, dan sisa anggaran.',
            'items' => [
                self::item('saldo_awal', 'Saldo Awal / Pagu Tersedia (Angka)', '45.000.000'),
                self::item('saldo_awal_rupiah', 'Saldo Awal (Rp)', 'Rp 45.000.000'),
                self::item('total_realisasi', 'Total Realisasi ROB (Angka)', '18.500.000'),
                self::item('total_realisasi_rupiah', 'Total Realisasi ROB (Rp)', 'Rp 18.500.000'),
                self::item('sisa_anggaran', 'Sisa Anggaran (Angka)', '26.500.000'),
                self::item('sisa_anggaran_rupiah', 'Sisa Anggaran (Rp)', 'Rp 26.500.000'),
                self::item('jumlah_rekening', 'Jumlah Kode Rekening', '8'),
                self::item('jumlah_transaksi', 'Jumlah Baris Transaksi', '25'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function robTableGroup(): array
    {
        return [
            'group' => 'Baris Rincian Objek Belanja (ROB)',
            'type' => 'table',
            'description' => 'Baris terkelompok per rekening belanja (berisi baris header rekening, baris transaksi, dan baris subtotal rekening).',
            'items' => [
                self::item('item_no', 'Nomor Urut', '1'),
                self::item('item_jenis_baris', 'Jenis Baris (Header / Transaksi / Subtotal)', 'Transaksi'),
                self::item('item_kode_rekening', 'Kode Rekening Belanja', '5.1.02.01.01.0024'),
                self::item('item_nama_rekening', 'Nama Rekening Belanja', 'Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor'),
                self::item('item_tanggal', 'Tanggal Transaksi', '15-12-2025'),
                self::item('item_no_bukti', 'Nomor Bukti', 'BNU01'),
                self::item('item_uraian', 'Uraian Belanja / Label Kelompok', 'Pembelian Kertas HVS A4'),
                self::item('item_realisasi', 'Nilai Realisasi (Angka)', '750.000'),
                self::item('item_realisasi_rupiah', 'Nilai Realisasi (Rp)', 'Rp 750.000'),
                self::item('item_jumlah', 'Jumlah Kumulatif / Subtotal (Angka)', '2.250.000'),
                self::item('item_jumlah_rupiah', 'Jumlah Kumulatif / Subtotal (Rp)', 'Rp 2.250.000'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function regSummaryGroup(): array
    {
        return [
            'group' => 'Data Registrasi Penutupan Kas',
            'type' => 'text',
            'description' => 'Tanggal penutupan, posisi kas buku, kas fisik tunai, saldo bank, dan selisih kas.',
            'items' => [
                self::item('tanggal_penutupan', 'Tanggal Penutupan Kas', '31 Desember 2025'),
                self::item('tanggal_penutupan_lalu', 'Tanggal Penutupan Kas Lalu', '30 November 2025'),
                self::item('nama_pemegang_kas', 'Nama Pemegang Kas / Bendahara', 'Siti Aminah, S.Pd'),
                self::item('jumlah_penerimaan', 'Jumlah Penerimaan (Angka)', '79.515.000'),
                self::item('jumlah_penerimaan_rupiah', 'Jumlah Penerimaan (Rp)', 'Rp 79.515.000'),
                self::item('jumlah_pengeluaran', 'Jumlah Pengeluaran (Angka)', '62.253.000'),
                self::item('jumlah_pengeluaran_rupiah', 'Jumlah Pengeluaran (Rp)', 'Rp 62.253.000'),
                self::item('saldo_buku', 'Saldo Buku / A (Angka)', '17.262.000'),
                self::item('saldo_buku_rupiah', 'Saldo Buku / A (Rp)', 'Rp 17.262.000'),
                self::item('saldo_kas', 'Saldo Kas Tunai / B (Angka)', '250.000'),
                self::item('saldo_kas_rupiah', 'Saldo Kas Tunai / B (Rp)', 'Rp 250.000'),
                self::item('saldo_bank', 'Saldo Kas di Bank (Angka)', '17.012.000'),
                self::item('saldo_bank_rupiah', 'Saldo Kas di Bank (Rp)', 'Rp 17.012.000'),
                self::item('total_uang_kertas', 'Sub Jumlah Uang Kertas (Angka)', '250.000'),
                self::item('total_uang_kertas_rupiah', 'Sub Jumlah Uang Kertas (Rp)', 'Rp 250.000'),
                self::item('total_uang_logam', 'Sub Jumlah Uang Logam (Angka)', '0'),
                self::item('total_uang_logam_rupiah', 'Sub Jumlah Uang Logam (Rp)', 'Rp 0'),
                self::item('total_kas_fisik', 'Total Kas Fisik (Kertas + Logam + Bank)', '17.262.000'),
                self::item('total_kas_fisik_rupiah', 'Total Kas Fisik (Rp)', 'Rp 17.262.000'),
                self::item('selisih_kas', 'Perbedaan / Selisih Kas (Angka)', '0'),
                self::item('selisih_kas_rupiah', 'Perbedaan / Selisih Kas (Rp)', 'Rp 0'),
                self::item('penjelasan_selisih', 'Penjelasan Perbedaan Kas', 'Tidak terdapat selisih kas.'),
                self::item('terbilang_saldo_buku', 'Terbilang Saldo Buku', 'Tujuh Belas Juta Dua Ratus Enam Puluh Dua Ribu Rupiah'),
                self::item('terbilang_saldo_kas', 'Terbilang Saldo Kas Tunai', 'Dua Ratus Lima Puluh Ribu Rupiah'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function baSummaryGroup(): array
    {
        return [
            'group' => 'Data Berita Acara Pemeriksaan / Penutupan Kas',
            'type' => 'text',
            'description' => 'Hari/tanggal pemeriksaan, nomor SK, posisi kas buku, uang tunai, saldo bank, dan selisih.',
            'items' => [
                self::item('hari_penutupan', 'Hari Pemeriksaan Kas', 'Rabu'),
                self::item('tanggal_penutupan', 'Tanggal Penutupan / Pemeriksaan', '31 Desember 2025'),
                self::item('tanggal_pemeriksaan', 'Tanggal Pemeriksaan', '31 Desember 2025'),
                self::item('sk_kepala_sekolah', 'Nomor SK Kepala Sekolah', '800/123/SK/2025'),
                self::item('tanggal_sk_kepala_sekolah', 'Tanggal SK Kepala Sekolah', '02 Januari 2025'),
                self::item('sk_bendahara', 'Nomor SK Bendahara', '800/124/SK/2025'),
                self::item('tanggal_sk_bendahara', 'Tanggal SK Bendahara', '02 Januari 2025'),
                self::item('saldo_buku', 'Saldo Buku / BKU (Angka)', '17.262.000'),
                self::item('saldo_buku_rupiah', 'Saldo Buku / BKU (Rp)', 'Rp 17.262.000'),
                self::item('uang_tunai', 'Uang Tunai (Kertas + Logam)', '250.000'),
                self::item('uang_tunai_rupiah', 'Uang Tunai (Rp)', 'Rp 250.000'),
                self::item('total_uang_kertas', 'Sub Jumlah Uang Kertas', '250.000'),
                self::item('total_uang_kertas_rupiah', 'Sub Jumlah Uang Kertas (Rp)', 'Rp 250.000'),
                self::item('total_uang_logam', 'Sub Jumlah Uang Logam', '0'),
                self::item('total_uang_logam_rupiah', 'Sub Jumlah Uang Logam (Rp)', 'Rp 0'),
                self::item('saldo_bank', 'Saldo Bank', '17.012.000'),
                self::item('saldo_bank_rupiah', 'Saldo Bank (Rp)', 'Rp 17.012.000'),
                self::item('total_kas_fisik', 'Total Kas Fisik (Tunai + Bank)', '17.262.000'),
                self::item('total_kas_fisik_rupiah', 'Total Kas Fisik (Rp)', 'Rp 17.262.000'),
                self::item('selisih_kas', 'Perbedaan / Selisih Kas', '0'),
                self::item('selisih_kas_rupiah', 'Perbedaan / Selisih Kas (Rp)', 'Rp 0'),
                self::item('penjelasan_selisih', 'Penjelasan Perbedaan', 'Tidak terdapat selisih kas antara saldo buku dan saldo fisik.'),
                self::item('terbilang_saldo_buku', 'Terbilang Saldo Buku', 'Tujuh Belas Juta Dua Ratus Enam Puluh Dua Ribu Rupiah'),
                self::item('terbilang_total_kas', 'Terbilang Total Kas Fisik', 'Tujuh Belas Juta Dua Ratus Enam Puluh Dua Ribu Rupiah'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function lpkbSummaryGroup(): array
    {
        return [
            'group' => 'Data Laporan Penutupan Kas Bulanan (LPKB)',
            'type' => 'text',
            'description' => 'Nomor surat, tahap, teks pembuka, rincian Bagian A (A.1–A.4), dan Rekapitulasi Posisi Kas Bagian B (B.1–B.4).',
            'items' => [
                self::item('nomor_surat', 'Nomor Surat LPKB', '421.2/009/LPKB/IX/2026'),
                self::item('bulan_romawi', 'Bulan (Angka Romawi)', 'IX'),
                self::item('tahap_teks', 'Teks Tahap (Tahap Satu / Tahap Dua)', 'Tahap Dua'),
                self::item('tahap_romawi', 'Tahap (Romawi I / II)', 'II'),
                self::item('nama_dana_bendahara', 'Nama Dana Bendahara (Varian)', 'Dana BOSP Reguler'),
                self::item('tanggal_awal_bulan', 'Tanggal Awal Bulan', '1 September 2026'),
                self::item('tanggal_akhir_bulan', 'Tanggal Akhir Bulan', '30 September 2026'),
                self::item('tanggal_penutupan', 'Tanggal Penutupan / Tanda Tangan', '30 September 2026'),
                self::item('teks_pembuka', 'Paragraf Pembuka Resmi Lengkap', 'Dengan Memperhatikan Peraturan Menteri Dalam Negeri...'),
                self::item('saldo_awal', 'A.1 Saldo Awal Bulan (Angka)', '39.994.555'),
                self::item('saldo_awal_rupiah', 'A.1 Saldo Awal Bulan (Rp)', 'Rp 39.994.555'),
                self::item('jumlah_penerimaan', 'A.2 Jumlah Penerimaan (Angka)', '2.140.001'),
                self::item('jumlah_penerimaan_rupiah', 'A.2 Jumlah Penerimaan (Rp)', 'Rp 2.140.001'),
                self::item('jumlah_pengeluaran', 'A.3 Jumlah Pengeluaran (Angka)', '41.334.556'),
                self::item('jumlah_pengeluaran_rupiah', 'A.3 Jumlah Pengeluaran (Rp)', 'Rp 41.334.556'),
                self::item('saldo_akhir', 'A.4 Saldo Akhir Bulan (Angka)', '800.000'),
                self::item('saldo_akhir_rupiah', 'A.4 Saldo Akhir Bulan (Rp)', 'Rp 800.000'),
                self::item('terbilang_saldo_akhir', 'Terbilang Saldo Akhir', 'Delapan Ratus Ribu Rupiah'),
                self::item('saldo_kas_tunai', 'B.1 Saldo di Kas Tunai (Angka / "-" bila 0)', '800.000'),
                self::item('saldo_kas_tunai_rupiah', 'B.1 Saldo di Kas Tunai (Rp)', 'Rp 800.000'),
                self::item('saldo_bank', 'B.2 Saldo di Bank (Angka / "-" bila 0)', '-'),
                self::item('saldo_bank_rupiah', 'B.2 Saldo di Bank (Rp)', 'Rp 0'),
                self::item('pajak_belum_disetor', 'B.3 Pajak Belum Disetorkan (Angka / "-" bila 0)', '-'),
                self::item('pajak_belum_disetor_rupiah', 'B.3 Pajak Belum Disetorkan (Rp)', 'Rp 0'),
                self::item('saldo_total', 'B.4 Saldo Total (Angka)', '800.000'),
                self::item('saldo_total_rupiah', 'B.4 Saldo Total (Rp)', 'Rp 800.000'),
                self::item('terbilang_saldo_total', 'Terbilang Saldo Total', 'Delapan Ratus Ribu Rupiah'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function denominasiScalarGroup(): array
    {
        $items = [];
        foreach ([100000, 50000, 20000, 10000, 5000, 2000, 1000] as $nom) {
            $labelNom = number_format($nom, 0, ',', '.');
            $items[] = self::item("kertas_{$nom}_lembar", "Uang Kertas Rp {$labelNom} (Lembar)", '0');
            $items[] = self::item("kertas_{$nom}_jumlah", "Uang Kertas Rp {$labelNom} (Jumlah)", '0');
            $items[] = self::item("kertas_{$nom}_jumlah_rupiah", "Uang Kertas Rp {$labelNom} (Rp)", 'Rp 0');
        }
        foreach ([1000, 500, 200, 100] as $nom) {
            $labelNom = number_format($nom, 0, ',', '.');
            $items[] = self::item("logam_{$nom}_keping", "Uang Logam Rp {$labelNom} (Keping)", '0');
            $items[] = self::item("logam_{$nom}_jumlah", "Uang Logam Rp {$labelNom} (Jumlah)", '0');
            $items[] = self::item("logam_{$nom}_jumlah_rupiah", "Uang Logam Rp {$labelNom} (Rp)", 'Rp 0');
        }

        return [
            'group' => 'Rincian Pecahan Uang Kertas & Logam (Tag Langsung)',
            'type' => 'text',
            'description' => 'Gunakan langsung di sel tabel pecahan tetap pada template Word Anda.',
            'items' => $items,
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function denominasiTableGroup(): array
    {
        return [
            'group' => 'Tabel Dinamis Pecahan Uang (Opsional)',
            'type' => 'table',
            'description' => 'Alternatif jika ingin menampilkan seluruh pecahan uang kertas & logam sebagai 1 tabel dinamis.',
            'items' => [
                self::item('item_no', 'Nomor Urut', '1'),
                self::item('item_jenis_uang', 'Jenis (Uang Kertas / Uang Logam)', 'Uang Kertas'),
                self::item('item_pecahan', 'Pecahan (Angka)', '100.000'),
                self::item('item_pecahan_rupiah', 'Pecahan (Rp)', 'Rp 100.000'),
                self::item('item_satuan', 'Satuan (Lembar / Keping)', 'Lembar'),
                self::item('item_jumlah_satuan', 'Jumlah Lembar/Keping', '2'),
                self::item('item_nilai', 'Total Nilai (Angka)', '200.000'),
                self::item('item_nilai_rupiah', 'Total Nilai (Rp)', 'Rp 200.000'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function realisasiSummaryGroup(): array
    {
        $items = [
            self::item('jenis_laporan_label', 'Jenis Laporan (Bulanan / Tahap / Tahunan)', 'Tahunan'),
            self::item('tanggal_awal_periode', 'Tanggal Awal Periode', '01 Januari 2025'),
            self::item('tanggal_akhir_periode', 'Tanggal Akhir Periode', '31 Desember 2025'),
            self::item('pagu_anggaran', 'Pagu Anggaran (Angka)', '120.000.000'),
            self::item('pagu_anggaran_rupiah', 'Pagu Anggaran (Rp)', 'Rp 120.000.000'),
            self::item('saldo_periode_sebelumnya', 'Saldo Periode Sebelumnya', '0'),
            self::item('saldo_periode_sebelumnya_rupiah', 'Saldo Periode Sebelumnya (Rp)', 'Rp 0'),
            self::item('total_penerimaan', 'Total Penerimaan Periode Ini', '120.000.000'),
            self::item('total_penerimaan_rupiah', 'Total Penerimaan Periode Ini (Rp)', 'Rp 120.000.000'),
            self::item('total_penggunaan', 'Total Penggunaan / Realisasi', '119.500.000'),
            self::item('total_penggunaan_rupiah', 'Total Penggunaan / Realisasi (Rp)', 'Rp 119.500.000'),
            self::item('akhir_saldo', 'Saldo Akhir Periode Ini', '500.000'),
            self::item('akhir_saldo_rupiah', 'Saldo Akhir Periode Ini (Rp)', 'Rp 500.000'),
        ];

        for ($i = 1; $i <= 12; $i++) {
            $items[] = self::item("nama_komponen_{$i}", "Nama Komponen BOSP {$i}", "Komponen {$i}");
            $items[] = self::item("total_komponen_{$i}", "Total Realisasi Komponen {$i}", '0');
            $items[] = self::item("total_komponen_{$i}_rupiah", "Total Realisasi Komponen {$i} (Rp)", 'Rp 0');
        }

        return [
            'group' => 'Ringkasan Realisasi Penggunaan Dana & Total per Komponen',
            'type' => 'text',
            'description' => 'Ringkasan keuangan periode dan total per kolom 12 komponen penggunaan dana BOSP.',
            'items' => $items,
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function realisasiTableGroup(): array
    {
        $items = [
            self::item('item_no', 'Nomor Urut Standar / Program', '1'),
            self::item('item_program_kegiatan', 'Nama Program / 8 SNP', 'Pengembangan Kompetensi Lulusan'),
        ];
        for ($i = 1; $i <= 12; $i++) {
            $items[] = self::item("item_komponen_{$i}", "Nilai Komponen {$i}", '0');
        }
        $items[] = self::item('item_jumlah', 'Jumlah per Program (Angka)', '12.500.000');
        $items[] = self::item('item_jumlah_rupiah', 'Jumlah per Program (Rp)', 'Rp 12.500.000');

        return [
            'group' => 'Baris Matriks 8 Program × 12 Komponen BOSP',
            'type' => 'table',
            'description' => 'Satu baris template tabel untuk 8 Standar Nasional Pendidikan / Program.',
            'items' => $items,
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function rekRealisasiSummaryGroup(): array
    {
        return [
            'group' => 'Ringkasan Realisasi per Rekening Belanja',
            'type' => 'text',
            'description' => 'Nilai realisasi per kelompok rekening belanja (Pakai Habis, Barang & Jasa, Modal Peralatan, Aset Lainnya).',
            'items' => [
                self::item('fase_label', 'Fase / Tahap Realisasi', 'Tahunan'),
                self::item('pakai_habis', 'Belanja Bahan Pakai Habis (5.1.02.01)', '35.000.000'),
                self::item('pakai_habis_rupiah', 'Belanja Bahan Pakai Habis (Rp)', 'Rp 35.000.000'),
                self::item('barang_jasa', 'Belanja Barang & Jasa (5.1.02.02-04)', '52.000.000'),
                self::item('barang_jasa_rupiah', 'Belanja Barang & Jasa (Rp)', 'Rp 52.000.000'),
                self::item('modal_peralatan', 'Belanja Modal Peralatan & Mesin (5.2.02)', '24.000.000'),
                self::item('modal_peralatan_rupiah', 'Belanja Modal Peralatan & Mesin (Rp)', 'Rp 24.000.000'),
                self::item('modal_aset_lain', 'Belanja Modal Aset Tetap Lainnya (5.2.05)', '8.500.000'),
                self::item('modal_aset_lain_rupiah', 'Belanja Modal Aset Tetap Lainnya (Rp)', 'Rp 8.500.000'),
                self::item('total_realisasi', 'Total Realisasi Seluruh Rekening', '119.500.000'),
                self::item('total_realisasi_rupiah', 'Total Realisasi Seluruh Rekening (Rp)', 'Rp 119.500.000'),
                self::item('terbilang_total_realisasi', 'Terbilang Total Realisasi', 'Seratus Sembilan Belas Juta Lima Ratus Ribu Rupiah'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function rekRealisasiTableGroup(): array
    {
        return [
            'group' => 'Baris Kelompok Rekening Realisasi',
            'type' => 'table',
            'description' => 'Tabel 4 kelompok rekening belanja utama beserta persentasenya.',
            'items' => [
                self::item('item_no', 'Nomor Urut', '1'),
                self::item('item_kategori', 'Nama Kelompok Belanja', 'Belanja Bahan Pakai Habis'),
                self::item('item_kode_kelompok', 'Kode Kelompok Rekening', '5.1.02.01'),
                self::item('item_realisasi', 'Nilai Realisasi (Angka)', '35.000.000'),
                self::item('item_realisasi_rupiah', 'Nilai Realisasi (Rp)', 'Rp 35.000.000'),
                self::item('item_persentase', 'Persentase dari Total', '29,29%'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bhpBhmSummaryGroup(string $title): array
    {
        return [
            'group' => 'Ringkasan '.$title,
            'type' => 'text',
            'description' => 'Info periode, jumlah item, dan total nilai pembelanjaan.',
            'items' => [
                self::item('jenis_laporan_label', 'Jenis Periode (Bulanan / Tahap / Tahunan)', 'Bulanan'),
                self::item('tanggal_awal_periode', 'Tanggal Awal Periode', '01 Desember 2025'),
                self::item('tanggal_akhir_periode', 'Tanggal Akhir Periode', '31 Desember 2025'),
                self::item('jumlah_item', 'Jumlah Baris Barang', '12'),
                self::item('total_volume', 'Total Kuantitas / Volume', '48'),
                self::item('total_nilai', 'Total Nilai Pembelian (Angka)', '8.750.000'),
                self::item('total_nilai_rupiah', 'Total Nilai Pembelian (Rp)', 'Rp 8.750.000'),
                self::item('terbilang_total_nilai', 'Terbilang Total Nilai', 'Delapan Juta Tujuh Ratus Lima Puluh Ribu Rupiah'),
            ],
        ];
    }

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    private static function bhpBhmTableGroup(string $title): array
    {
        return [
            'group' => $title,
            'type' => 'table',
            'description' => 'Letakkan seluruh tag dalam 1 baris tabel Word untuk daftar rincian barang.',
            'items' => [
                self::item('item_no', 'Nomor Urut', '1'),
                self::item('item_tanggal', 'Tanggal Transaksi', '15-12-2025'),
                self::item('item_kode_kegiatan', 'Kode Kegiatan', '03.03.19'),
                self::item('item_kode_rekening', 'Kode Rekening', '5.1.02.01.01.0024'),
                self::item('item_no_bukti', 'Nomor Bukti', 'BNU01'),
                self::item('item_uraian', 'Nama / Uraian Barang', 'Kertas HVS A4 70gr'),
                self::item('item_volume', 'Volume / Qty', '10'),
                self::item('item_satuan', 'Satuan', 'Rim'),
                self::item('item_harga_satuan', 'Harga Satuan (Angka)', '55.000'),
                self::item('item_harga_satuan_rupiah', 'Harga Satuan (Rp)', 'Rp 55.000'),
                self::item('item_jumlah', 'Jumlah Harga (Angka)', '550.000'),
                self::item('item_jumlah_rupiah', 'Jumlah Harga (Rp)', 'Rp 550.000'),
            ],
        ];
    }

    /**
     * @return array{key: string, tag: string, label: string, example: string}
     */
    private static function item(string $key, string $label, string $example): array
    {
        return [
            'key' => $key,
            'tag' => '${'.$key.'}',
            'label' => $label,
            'example' => $example,
        ];
    }
}
