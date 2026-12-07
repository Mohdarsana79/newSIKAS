<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Exceptions\KwitansiTemplateException;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\Concerns\BuildsLaporanTemplatePayloads;
use App\Services\RekapitulasiTemplates\RekapitulasiStarterDocxFactory;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplateCatalog;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplateDataResolver;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplatePayloadBuilder;
use App\Support\OfficialIdLabel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

class SpjTemplateService extends SpjDocxTemplateEngine
{
    use BuildsLaporanTemplatePayloads;

    /** @var array<string, array<int, string>> */
    public const ITEM_TABLE_VARIABLES_BY_TYPE = [
        SpjTemplate::TYPE_TANDA_TERIMA => [
            'item_no',
            'item_nama',
            'item_penerima',
            'item_volume',
            'item_satuan',
            'item_harga',
            'item_harga_rupiah',
            'item_subtotal',
            'item_subtotal_rupiah',
            'item_pajak',
            'item_pajak_rupiah',
            'item_bersih',
            'item_bersih_rupiah',
        ],
        SpjTemplate::TYPE_BAST => [
            'item_no',
            'item_nama',
            'item_volume',
            'item_satuan',
            'item_kondisi',
            'item_harga',
            'item_harga_rupiah',
            'item_subtotal',
            'item_subtotal_rupiah',
        ],
        SpjTemplate::TYPE_SURAT_PESANAN => [
            'item_no',
            'item_nama',
            'item_volume',
            'item_satuan',
            'item_harga',
            'item_harga_rupiah',
            'item_subtotal',
            'item_subtotal_rupiah',
        ],
        SpjTemplate::TYPE_BAP => [
            'item_no',
            'item_nama',
            'item_volume',
            'item_satuan',
            'item_harga',
            'item_harga_rupiah',
            'item_subtotal',
            'item_subtotal_rupiah',
        ],
        SpjTemplate::TYPE_SPK => [
            'item_no',
            'item_nama',
            'item_spesifikasi',
            'item_qty',
            'item_volume',
            'item_satuan',
            'item_harga',
            'item_harga_rupiah',
            'item_subtotal',
            'item_subtotal_rupiah',
        ],
        SpjTemplate::TYPE_REKENING_KORAN => [
            'item_no',
            'item_tanggal',
            'item_no_arsip',
            'item_kode',
            'item_keterangan',
            'item_debet',
            'item_kredit',
            'item_saldo',
            'item_dk',
            'item_user_id',
            'item_cab_lok',
        ],
        SpjTemplate::TYPE_SPMTH => [],
        SpjTemplate::TYPE_SPTJ => [],
        SpjTemplate::TYPE_SP2B => [],
        SpjTemplate::TYPE_LPH => [
            'item_no',
            'item_kode_rekening',
            'item_nama_rekening',
            'item_uraian',
            'item_realisasi',
            'item_realisasi_rupiah',
        ],
    ];

    public function assertValidType(string $type): void
    {
        if (! in_array($type, SpjTemplate::TYPES, true)) {
            throw new KwitansiTemplateException('Jenis dokumen template tidak dikenali.');
        }
    }

    /**
     * Katalog variabel lengkap per jenis dokumen SPJ.
     *
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    public function variableCatalog(string $type): array
    {
        $this->assertValidType($type);

        if (in_array($type, SpjTemplate::REKAPITULASI_TYPES, true)) {
            return RekapitulasiTemplateCatalog::catalogForType(
                $type,
                $this->schoolIdentityCatalogGroup(),
                $this->imageVariableCatalogGroup(),
            );
        }

        return match ($type) {
            SpjTemplate::TYPE_TANDA_TERIMA => $this->tandaTerimaCatalog(),
            SpjTemplate::TYPE_BAST => $this->bastCatalog(),
            SpjTemplate::TYPE_SURAT_PESANAN => $this->suratPesananCatalog(),
            SpjTemplate::TYPE_BAP => $this->bapCatalog(),
            SpjTemplate::TYPE_SPK => $this->spkCatalog(),
            SpjTemplate::TYPE_REKENING_KORAN => $this->rekeningKoranCatalog(),
            SpjTemplate::TYPE_SPMTH => $this->spmthCatalog(),
            SpjTemplate::TYPE_SPTJ => $this->sptjCatalog(),
            SpjTemplate::TYPE_SP2B => $this->sp2bCatalog(),
            SpjTemplate::TYPE_LPH => $this->lphCatalog(),
        };
    }

    /**
     * @return array<int, string>
     */
    public function recognizedVariableKeys(string $type): array
    {
        $keys = [];
        foreach ($this->variableCatalog($type) as $group) {
            foreach ($group['items'] as $item) {
                $keys[] = $item['key'];
            }
        }

        return $keys;
    }

    /**
     * @return array<int, string>
     */
    public function itemTableKeysForType(string $type): array
    {
        $this->assertValidType($type);

        if (in_array($type, SpjTemplate::REKAPITULASI_TYPES, true)) {
            return RekapitulasiTemplateCatalog::itemTableKeysForType($type);
        }

        return self::ITEM_TABLE_VARIABLES_BY_TYPE[$type];
    }

    /**
     * @return array{recognized: array<int, string>, unrecognized: array<int, string>, unclosed: array<int, string>, item_table_vars: array<int, string>, image_vars: array<int, string>, has_item_table: bool}
     *
     * @throws KwitansiTemplateException
     */
    public function analyzeTemplateFile(string $fullPath, string $type): array
    {
        $this->assertValidType($type);

        return $this->analyzeTemplateFileAgainstKeys(
            $fullPath,
            $this->recognizedVariableKeys($type),
            $this->itemTableKeysForType($type)
        );
    }

    /**
     * Kompilasi 1 dokumen SPJ menjadi file .docx temporer.
     *
     * @throws KwitansiTemplateException
     */
    public function compileSingleDocx(SpjTemplate $template, Model $record, string $variant): string
    {
        $type = (string) $template->document_type;
        $this->assertValidType($type);

        $payload = $this->buildDocumentVariables($type, $record, $variant);
        $supportsCustomFormVars = in_array($type, SpjTemplate::CUSTOM_FORM_TYPES, true);
        if ($supportsCustomFormVars) {
            $payload['text'] = $this->mergeTemplateUnrecognizedDefaults($template, $payload['text']);
        }

        return $this->compileDocxFromPayload(
            $template->file_path,
            $payload,
            $this->itemTableKeysForType($type),
            $type.'_custom_',
            'File template '.SpjTemplate::labelForType($type).' tidak ditemukan di penyimpanan.',
            $supportsCustomFormVars
        );
    }

    /**
     * Kompilasi banyak dokumen SPJ (mis. Download All Tanda Terima) menjadi 1 file .docx multipage.
     *
     * @param  Collection<int, Model>  $records
     *
     * @throws KwitansiTemplateException
     */
    public function compileBulkDocx(SpjTemplate $template, Collection $records, string $variant): string
    {
        $type = (string) $template->document_type;
        $this->assertValidType($type);

        if ($records->isEmpty()) {
            throw new KwitansiTemplateException('Tidak ada data '.SpjTemplate::labelForType($type).' untuk dikompilasi.');
        }

        if ($records->count() === 1) {
            return $this->compileSingleDocx($template, $records->first(), $variant);
        }

        $compiledPaths = [];
        try {
            foreach ($records as $record) {
                $compiledPaths[] = $this->compileSingleDocx($template, $record, $variant);
            }

            return $this->mergeCompiledDocxFiles($compiledPaths);
        } finally {
            foreach ($compiledPaths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * Petakan model dokumen (TandaTerima / Bast / SuratPesanan) ke payload text, items, images, kop_border.
     *
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    public function buildDocumentVariables(string $type, Model $record, string $variant): array
    {
        $this->assertValidType($type);

        return match ($type) {
            SpjTemplate::TYPE_TANDA_TERIMA => $this->buildTandaTerimaVariables($record, $variant),
            SpjTemplate::TYPE_BAST => $this->buildBastVariables($record, $variant),
            SpjTemplate::TYPE_SURAT_PESANAN => $this->buildSuratPesananVariables($record, $variant),
            SpjTemplate::TYPE_BAP => $this->buildBapVariables($record, $variant),
            SpjTemplate::TYPE_SPK => $this->buildSpkVariables($record, $variant),
            SpjTemplate::TYPE_REKENING_KORAN => $this->buildRekeningKoranVariables($record, $variant),
            SpjTemplate::TYPE_SPMTH => $this->buildSpmthVariables($record, $variant),
            SpjTemplate::TYPE_SPTJ => $this->buildSptjVariables($record, $variant),
            SpjTemplate::TYPE_SP2B => $this->buildSp2bVariables($record, $variant),
            SpjTemplate::TYPE_LPH => $this->buildLphVariables($record, $variant),
        };
    }

    /**
     * Kompilasi dokumen Rekapitulasi (1 bulan/periode atau multi-bulan Tahap 1/Tahap 2/Tahunan)
     * menjadi file .docx temporer.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws KwitansiTemplateException
     */
    public function compileRekapitulasiDocx(SpjTemplate $template, string $variant, array $params): string
    {
        $type = (string) $template->document_type;
        if (! in_array($type, SpjTemplate::REKAPITULASI_TYPES, true)) {
            throw new KwitansiTemplateException('Jenis dokumen template bukan tipe Rekapitulasi.');
        }

        $resolver = app(RekapitulasiTemplateDataResolver::class);
        $builder = app(RekapitulasiTemplatePayloadBuilder::class);

        $bulanInput = (string) ($params['bulan'] ?? 'januari');
        $months = $resolver->expandMonthsForMonthlyDoc($type, $bulanInput);

        if (count($months) === 1) {
            $singleParams = $params;
            if ($resolver->isMonthlyBookType($type)) {
                $singleParams['bulan'] = $months[0];
            }

            return $this->compileSingleRekapitulasiMonthDocx($template, $variant, $singleParams, $resolver, $builder);
        }

        $compiledPaths = [];
        try {
            foreach ($months as $monthSlug) {
                $monthParams = $params;
                $monthParams['bulan'] = $monthSlug;
                $compiledPaths[] = $this->compileSingleRekapitulasiMonthDocx($template, $variant, $monthParams, $resolver, $builder);
            }

            return $this->mergeCompiledDocxFiles($compiledPaths);
        } finally {
            foreach ($compiledPaths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $params
     *
     * @throws KwitansiTemplateException
     */
    protected function compileSingleRekapitulasiMonthDocx(
        SpjTemplate $template,
        string $variant,
        array $params,
        RekapitulasiTemplateDataResolver $resolver,
        RekapitulasiTemplatePayloadBuilder $builder,
    ): string {
        $type = (string) $template->document_type;
        $resolved = $resolver->resolve($type, $variant, $params);
        $sekolah = $resolved['sekolah'];

        $built = $builder->build(
            $type,
            $resolved,
            $this->baseSchoolText($sekolah),
            fn (float|int $n): string => $this->formatNumber($n),
            fn (float|int $n): string => $this->formatRupiah($n),
            fn (float|int $n): string => $this->convertToText($n),
        );

        $text = $built['text'];

        // Suntikkan nilai default tag kustom tambahan milik template (bila diisi di modal Kelola Template)
        $customDefaults = is_array($template->default_custom_values) ? $template->default_custom_values : [];
        foreach ($customDefaults as $rawKey => $rawVal) {
            $key = trim((string) preg_replace('/^\$\{?|\}?$/', '', (string) $rawKey));
            if ($key !== '' && ! array_key_exists($key, $text)) {
                $text[$key] = trim((string) ($rawVal ?? ''));
            }
        }

        // Pastikan seluruh tag kustom tak dikenal yang belum diisi menjadi '' (tidak bocor sebagai ${...})
        $text = $this->mergeTemplateUnrecognizedDefaults($template, $text);

        $payload = [
            'text' => $text,
            'items' => $built['items'],
            'images' => $this->baseSchoolImages($sekolah),
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];

        return $this->compileDocxFromPayload(
            $template->file_path,
            $payload,
            $this->itemTableKeysForType($type),
            $type.'_custom_',
            'File template '.SpjTemplate::labelForType($type).' tidak ditemukan di penyimpanan.',
            true
        );
    }

    /**
     * Buat contoh file template .docx siap edit untuk jenis dokumen tertentu.
     */
    public function generateSampleDocx(string $type): string
    {
        $this->assertValidType($type);

        if (in_array($type, SpjTemplate::REKAPITULASI_TYPES, true)) {
            return (new RekapitulasiStarterDocxFactory)->generate($type, $this->ensureTempDir());
        }

        return match ($type) {
            SpjTemplate::TYPE_TANDA_TERIMA => $this->generateTandaTerimaSampleDocx(),
            SpjTemplate::TYPE_BAST => $this->generateBastSampleDocx(),
            SpjTemplate::TYPE_SURAT_PESANAN => $this->generateSuratPesananSampleDocx(),
            SpjTemplate::TYPE_BAP => $this->generateBapSampleDocx(),
            SpjTemplate::TYPE_SPK => $this->generateSpkSampleDocx(),
            SpjTemplate::TYPE_REKENING_KORAN => $this->generateRekeningKoranSampleDocx(),
            SpjTemplate::TYPE_SPMTH => $this->generateSpmthSampleDocx(),
            SpjTemplate::TYPE_SPTJ => $this->generateSptjSampleDocx(),
            SpjTemplate::TYPE_SP2B => $this->generateSp2bSampleDocx(),
            SpjTemplate::TYPE_LPH => $this->generateLphSampleDocx(),
        };
    }

    // -------------------------------------------------------------------------
    // Variable Catalogs
    // -------------------------------------------------------------------------

    /**
     * @return array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}
     */
    protected function schoolIdentityCatalogGroup(): array
    {
        return [
            'group' => 'Identitas Sekolah',
            'type' => 'text',
            'description' => 'Diambil otomatis dari Profil Sekolah.',
            'items' => [
                ['key' => 'nama_sekolah', 'tag' => '${nama_sekolah}', 'label' => 'Nama Sekolah', 'example' => 'SDN 1 Nusantara'],
                ['key' => 'npsn', 'tag' => '${npsn}', 'label' => 'NPSN', 'example' => '20212345'],
                ['key' => 'alamat_sekolah', 'tag' => '${alamat_sekolah}', 'label' => 'Alamat Sekolah', 'example' => 'Jl. Pendidikan No. 10'],
                ['key' => 'kelurahan_desa', 'tag' => '${kelurahan_desa}', 'label' => 'Kelurahan / Desa', 'example' => 'Sukamaju'],
                ['key' => 'kecamatan', 'tag' => '${kecamatan}', 'label' => 'Kecamatan', 'example' => 'Cibeunying'],
                ['key' => 'kabupaten_kota', 'tag' => '${kabupaten_kota}', 'label' => 'Kabupaten / Kota', 'example' => 'Kab. Bandung'],
                ['key' => 'provinsi', 'tag' => '${provinsi}', 'label' => 'Provinsi', 'example' => 'Jawa Barat'],
                ['key' => 'status_sekolah', 'tag' => '${status_sekolah}', 'label' => 'Status Sekolah', 'example' => 'Negeri'],
                ['key' => 'jenjang_sekolah', 'tag' => '${jenjang_sekolah}', 'label' => 'Jenjang Sekolah', 'example' => 'SD'],
            ],
        ];
    }

    /**
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    protected function tandaTerimaCatalog(): array
    {
        return [
            $this->schoolIdentityCatalogGroup(),
            [
                'group' => 'Anggaran & Kode',
                'type' => 'text',
                'description' => 'Menyesuaikan varian BOSP (Reguler / Kinerja / SiLPA) & penganggaran aktif.',
                'items' => [
                    ['key' => 'tahun_anggaran', 'tag' => '${tahun_anggaran}', 'label' => 'Tahun Anggaran', 'example' => '2026'],
                    ['key' => 'sumber_dana', 'tag' => '${sumber_dana}', 'label' => 'Sumber Dana (Varian)', 'example' => 'BOSP Reguler'],
                    ['key' => 'tahap', 'tag' => '${tahap}', 'label' => 'Tahap Penyaluran', 'example' => 'THP-I'],
                    ['key' => 'no_bukti', 'tag' => '${no_bukti}', 'label' => 'Nomor Bukti / ID Transaksi', 'example' => 'BNU01'],
                    ['key' => 'kode_kegiatan', 'tag' => '${kode_kegiatan}', 'label' => 'Kode Kegiatan Lengkap', 'example' => '07.12.01'],
                    ['key' => 'kode_program', 'tag' => '${kode_program}', 'label' => 'Kode Program', 'example' => '07'],
                    ['key' => 'program', 'tag' => '${program}', 'label' => 'Nama Program', 'example' => 'Pengembangan Standar Pembiayaan'],
                    ['key' => 'kode_sub_program', 'tag' => '${kode_sub_program}', 'label' => 'Kode Sub Program', 'example' => '07.12'],
                    ['key' => 'sub_program', 'tag' => '${sub_program}', 'label' => 'Nama Sub Program', 'example' => 'Pembayaran Honor'],
                    ['key' => 'uraian_kegiatan', 'tag' => '${uraian_kegiatan}', 'label' => 'Uraian Kegiatan', 'example' => 'Pembayaran Honor Guru'],
                    ['key' => 'kode_rekening', 'tag' => '${kode_rekening}', 'label' => 'Kode Rekening Belanja', 'example' => '5.1.02.02.01.0013'],
                    ['key' => 'rincian_objek', 'tag' => '${rincian_objek}', 'label' => 'Rincian Objek Belanja', 'example' => 'Belanja Jasa Tenaga Pendidikan'],
                ],
            ],
            [
                'group' => 'Transaksi, Honor & Pajak',
                'type' => 'text',
                'description' => 'Data penerima, volume/satuan utama, jumlah bruto, potongan pajak, dan jumlah diterima bersih.',
                'items' => [
                    ['key' => 'uraian', 'tag' => '${uraian}', 'label' => 'Uraian Pembayaran', 'example' => 'Honor Guru Honorer Bulan Maret'],
                    ['key' => 'uraian_bku', 'tag' => '${uraian_bku}', 'label' => 'Uraian BKU Asli', 'example' => 'Pembayaran Honor'],
                    ['key' => 'penerima', 'tag' => '${penerima}', 'label' => 'Nama Penerima', 'example' => 'Ahmad Hidayat, S.Pd'],
                    ['key' => 'volume', 'tag' => '${volume}', 'label' => 'Volume Utama', 'example' => '1'],
                    ['key' => 'satuan', 'tag' => '${satuan}', 'label' => 'Satuan Utama', 'example' => 'OB'],
                    ['key' => 'harga_satuan', 'tag' => '${harga_satuan}', 'label' => 'Harga Satuan Utama (Angka)', 'example' => '1.000.000'],
                    ['key' => 'harga_satuan_rupiah', 'tag' => '${harga_satuan_rupiah}', 'label' => 'Harga Satuan Utama (Rp)', 'example' => 'Rp 1.000.000'],
                    ['key' => 'jumlah_angka', 'tag' => '${jumlah_angka}', 'label' => 'Jumlah Bruto (Angka)', 'example' => '1.000.000'],
                    ['key' => 'jumlah_rupiah', 'tag' => '${jumlah_rupiah}', 'label' => 'Jumlah Bruto (Rp)', 'example' => 'Rp 1.000.000'],
                    ['key' => 'ppn', 'tag' => '${ppn}', 'label' => 'PPn (Rp)', 'example' => 'Rp 0'],
                    ['key' => 'pph', 'tag' => '${pph}', 'label' => 'PPh (Rp)', 'example' => 'Rp 50.000'],
                    ['key' => 'pb1', 'tag' => '${pb1}', 'label' => 'PB1 / Pajak Daerah (Rp)', 'example' => 'Rp 0'],
                    ['key' => 'potongan_pajak', 'tag' => '${potongan_pajak}', 'label' => 'Potongan Pajak (Rp)', 'example' => 'Rp 50.000'],
                    ['key' => 'potongan_pajak_angka', 'tag' => '${potongan_pajak_angka}', 'label' => 'Potongan Pajak (Angka)', 'example' => '50.000'],
                    ['key' => 'jumlah_diterima', 'tag' => '${jumlah_diterima}', 'label' => 'Jumlah Diterima Bersih (Angka)', 'example' => '950.000'],
                    ['key' => 'jumlah_diterima_rupiah', 'tag' => '${jumlah_diterima_rupiah}', 'label' => 'Jumlah Diterima Bersih (Rp)', 'example' => 'Rp 950.000'],
                    ['key' => 'terbilang', 'tag' => '${terbilang}', 'label' => 'Terbilang Jumlah Bruto', 'example' => 'Satu juta rupiah'],
                    ['key' => 'terbilang_title', 'tag' => '${terbilang_title}', 'label' => 'Terbilang Bruto (Kapital Awal)', 'example' => 'Satu Juta Rupiah'],
                    ['key' => 'terbilang_diterima', 'tag' => '${terbilang_diterima}', 'label' => 'Terbilang Jumlah Diterima', 'example' => 'Sembilan ratus lima puluh ribu rupiah'],
                    ['key' => 'terbilang_diterima_title', 'tag' => '${terbilang_diterima_title}', 'label' => 'Terbilang Diterima (Kapital Awal)', 'example' => 'Sembilan Ratus Lima Puluh Ribu Rupiah'],
                    ['key' => 'tanggal_transaksi', 'tag' => '${tanggal_transaksi}', 'label' => 'Tanggal Transaksi', 'example' => '15 Maret 2026'],
                    ['key' => 'tanggal_lunas', 'tag' => '${tanggal_lunas}', 'label' => 'Tanggal Lunas Bayar', 'example' => 'Lunas Bayar, 15 Maret 2026'],
                    ['key' => 'bulan_transaksi', 'tag' => '${bulan_transaksi}', 'label' => 'Bulan Transaksi', 'example' => 'Maret'],
                ],
            ],
            [
                'group' => 'Penanggung Jawab',
                'type' => 'text',
                'description' => 'Data Kepala Sekolah, Bendahara, dan Komite dari Penganggaran.',
                'items' => [
                    ['key' => 'kepala_sekolah', 'tag' => '${kepala_sekolah}', 'label' => 'Nama Kepala Sekolah', 'example' => 'Dra. Siti Aminah'],
                    ['key' => 'label_nip_kepala_sekolah', 'tag' => '${label_nip_kepala_sekolah}', 'label' => 'Jenis Identitas KS (NIP/NIY/NUPTK)', 'example' => 'NIP'],
                    ['key' => 'nip_kepala_sekolah', 'tag' => '${nip_kepala_sekolah}', 'label' => 'NIP/NIY/NUPTK Kepala Sekolah', 'example' => '197001011998022001'],
                    ['key' => 'nip_kepala_sekolah_lengkap', 'tag' => '${nip_kepala_sekolah_lengkap}', 'label' => 'Label + Nomor Identitas KS', 'example' => 'NIP. 197001011998022001'],
                    ['key' => 'bendahara', 'tag' => '${bendahara}', 'label' => 'Nama Bendahara', 'example' => 'Budi Santoso, S.Pd'],
                    ['key' => 'label_nip_bendahara', 'tag' => '${label_nip_bendahara}', 'label' => 'Jenis Identitas Bendahara (NIP/NIY/NUPTK)', 'example' => 'NIP'],
                    ['key' => 'nip_bendahara', 'tag' => '${nip_bendahara}', 'label' => 'NIP/NIY/NUPTK Bendahara', 'example' => '198505122010011005'],
                    ['key' => 'nip_bendahara_lengkap', 'tag' => '${nip_bendahara_lengkap}', 'label' => 'Label + Nomor Identitas Bendahara', 'example' => 'NIP. 198505122010011005'],
                    ['key' => 'komite', 'tag' => '${komite}', 'label' => 'Nama Ketua Komite', 'example' => 'H. Ahmad Fauzi'],
                ],
            ],
            [
                'group' => 'Tabel Daftar Penerima / Rincian (Baris Dinamis)',
                'type' => 'table',
                'description' => 'Letakkan 1 baris contoh di dalam tabel Word; otomatis digandakan sesuai jumlah baris rincian BKU.',
                'items' => [
                    ['key' => 'item_no', 'tag' => '${item_no}', 'label' => 'Nomor Urut Baris', 'example' => '1'],
                    ['key' => 'item_penerima', 'tag' => '${item_penerima}', 'label' => 'Nama Penerima', 'example' => 'Ahmad Hidayat, S.Pd'],
                    ['key' => 'item_nama', 'tag' => '${item_nama}', 'label' => 'Uraian / Nama Item', 'example' => 'Honor Guru Honorer'],
                    ['key' => 'item_volume', 'tag' => '${item_volume}', 'label' => 'Volume', 'example' => '1'],
                    ['key' => 'item_satuan', 'tag' => '${item_satuan}', 'label' => 'Satuan', 'example' => 'OB'],
                    ['key' => 'item_harga', 'tag' => '${item_harga}', 'label' => 'Harga Satuan (Angka)', 'example' => '1.000.000'],
                    ['key' => 'item_harga_rupiah', 'tag' => '${item_harga_rupiah}', 'label' => 'Harga Satuan (Rp)', 'example' => 'Rp 1.000.000'],
                    ['key' => 'item_subtotal', 'tag' => '${item_subtotal}', 'label' => 'Jumlah Bruto Baris (Angka)', 'example' => '1.000.000'],
                    ['key' => 'item_subtotal_rupiah', 'tag' => '${item_subtotal_rupiah}', 'label' => 'Jumlah Bruto Baris (Rp)', 'example' => 'Rp 1.000.000'],
                    ['key' => 'item_pajak', 'tag' => '${item_pajak}', 'label' => 'Potongan Pajak Baris (Angka)', 'example' => '50.000'],
                    ['key' => 'item_pajak_rupiah', 'tag' => '${item_pajak_rupiah}', 'label' => 'Potongan Pajak Baris (Rp)', 'example' => 'Rp 50.000'],
                    ['key' => 'item_bersih', 'tag' => '${item_bersih}', 'label' => 'Jumlah Diterima Baris (Angka)', 'example' => '950.000'],
                    ['key' => 'item_bersih_rupiah', 'tag' => '${item_bersih_rupiah}', 'label' => 'Jumlah Diterima Baris (Rp)', 'example' => 'Rp 950.000'],
                ],
            ],
            $this->imageVariableCatalogGroup(),
        ];
    }

    /**
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    protected function bastCatalog(): array
    {
        return [
            $this->schoolIdentityCatalogGroup(),
            [
                'group' => 'Nomor & Tanggal Berita Acara',
                'type' => 'text',
                'description' => 'Nomor BAST beserta format tanggal biasa maupun ejaan huruf untuk kalimat pembuka berita acara.',
                'items' => [
                    ['key' => 'nomor_bast', 'tag' => '${nomor_bast}', 'label' => 'Nomor BAST', 'example' => '001/BAST/BOSP/2026'],
                    ['key' => 'tanggal_bast', 'tag' => '${tanggal_bast}', 'label' => 'Tanggal BAST', 'example' => '15 Maret 2026'],
                    ['key' => 'hari_bast', 'tag' => '${hari_bast}', 'label' => 'Nama Hari BAST', 'example' => 'Minggu'],
                    ['key' => 'tanggal_bast_angka', 'tag' => '${tanggal_bast_angka}', 'label' => 'Tanggal BAST (Angka Hari)', 'example' => '15'],
                    ['key' => 'tanggal_bast_terbilang', 'tag' => '${tanggal_bast_terbilang}', 'label' => 'Tanggal BAST (Ejaan Huruf)', 'example' => 'lima belas'],
                    ['key' => 'bulan_bast', 'tag' => '${bulan_bast}', 'label' => 'Nama Bulan BAST', 'example' => 'Maret'],
                    ['key' => 'tahun_bast', 'tag' => '${tahun_bast}', 'label' => 'Tahun BAST (Angka)', 'example' => '2026'],
                    ['key' => 'tahun_bast_terbilang', 'tag' => '${tahun_bast_terbilang}', 'label' => 'Tahun BAST (Ejaan Huruf)', 'example' => 'dua ribu dua puluh enam'],
                    ['key' => 'tanggal_bast_lengkap', 'tag' => '${tanggal_bast_lengkap}', 'label' => 'Kalimat Tanggal Berita Acara', 'example' => 'Minggu tanggal lima belas bulan Maret tahun dua ribu dua puluh enam'],
                    ['key' => 'tahun_anggaran', 'tag' => '${tahun_anggaran}', 'label' => 'Tahun Anggaran', 'example' => '2026'],
                    ['key' => 'sumber_dana', 'tag' => '${sumber_dana}', 'label' => 'Sumber Dana (Varian)', 'example' => 'BOSP Reguler'],
                    ['key' => 'no_bukti', 'tag' => '${no_bukti}', 'label' => 'Nomor Bukti BKU', 'example' => 'BNU01'],
                    ['key' => 'uraian', 'tag' => '${uraian}', 'label' => 'Uraian Transaksi BKU', 'example' => 'Pengadaan ATK Sekolah'],
                ],
            ],
            [
                'group' => 'Pihak Pertama (Yang Menyerahkan)',
                'type' => 'text',
                'description' => 'Identitas penyedia / pihak yang menyerahkan barang.',
                'items' => [
                    ['key' => 'pihak_pertama_nama', 'tag' => '${pihak_pertama_nama}', 'label' => 'Nama Pihak Pertama', 'example' => 'Hendra Wijaya'],
                    ['key' => 'pihak_pertama_jabatan', 'tag' => '${pihak_pertama_jabatan}', 'label' => 'Jabatan Pihak Pertama', 'example' => 'Direktur / Pemilik'],
                    ['key' => 'pihak_pertama_instansi', 'tag' => '${pihak_pertama_instansi}', 'label' => 'Perusahaan / Instansi Pihak Pertama', 'example' => 'CV. Sumber Makmur'],
                    ['key' => 'pihak_pertama_alamat', 'tag' => '${pihak_pertama_alamat}', 'label' => 'Alamat Pihak Pertama', 'example' => 'Jl. Merdeka No. 45'],
                ],
            ],
            [
                'group' => 'Pihak Kedua (Yang Menerima) & Pengelola Sekolah',
                'type' => 'text',
                'description' => 'Identitas penerima barang beserta data Kepala Sekolah, Bendahara, dan Komite.',
                'items' => [
                    ['key' => 'pihak_kedua_nama', 'tag' => '${pihak_kedua_nama}', 'label' => 'Nama Pihak Kedua', 'example' => 'Dra. Siti Aminah'],
                    ['key' => 'pihak_kedua_jabatan', 'tag' => '${pihak_kedua_jabatan}', 'label' => 'Jabatan Pihak Kedua', 'example' => 'Kepala Sekolah'],
                    ['key' => 'pihak_kedua_instansi', 'tag' => '${pihak_kedua_instansi}', 'label' => 'Instansi Pihak Kedua', 'example' => 'SDN 1 Nusantara'],
                    ['key' => 'pihak_kedua_alamat', 'tag' => '${pihak_kedua_alamat}', 'label' => 'Alamat Pihak Kedua', 'example' => 'Jl. Pendidikan No. 10'],
                    ['key' => 'kepala_sekolah', 'tag' => '${kepala_sekolah}', 'label' => 'Nama Kepala Sekolah', 'example' => 'Dra. Siti Aminah'],
                    ['key' => 'label_nip_kepala_sekolah', 'tag' => '${label_nip_kepala_sekolah}', 'label' => 'Jenis Identitas KS (NIP/NIY/NUPTK)', 'example' => 'NIP'],
                    ['key' => 'nip_kepala_sekolah', 'tag' => '${nip_kepala_sekolah}', 'label' => 'NIP/NIY/NUPTK Kepala Sekolah', 'example' => '197001011998022001'],
                    ['key' => 'nip_kepala_sekolah_lengkap', 'tag' => '${nip_kepala_sekolah_lengkap}', 'label' => 'Label + Nomor Identitas KS', 'example' => 'NIP. 197001011998022001'],
                    ['key' => 'bendahara', 'tag' => '${bendahara}', 'label' => 'Nama Bendahara', 'example' => 'Budi Santoso, S.Pd'],
                    ['key' => 'label_nip_bendahara', 'tag' => '${label_nip_bendahara}', 'label' => 'Jenis Identitas Bendahara (NIP/NIY/NUPTK)', 'example' => 'NIP'],
                    ['key' => 'nip_bendahara', 'tag' => '${nip_bendahara}', 'label' => 'NIP/NIY/NUPTK Bendahara', 'example' => '198505122010011005'],
                    ['key' => 'nip_bendahara_lengkap', 'tag' => '${nip_bendahara_lengkap}', 'label' => 'Label + Nomor Identitas Bendahara', 'example' => 'NIP. 198505122010011005'],
                    ['key' => 'komite', 'tag' => '${komite}', 'label' => 'Nama Ketua Komite', 'example' => 'H. Ahmad Fauzi'],
                ],
            ],
            [
                'group' => 'Total Nilai & Terbilang',
                'type' => 'text',
                'description' => 'Nilai keseluruhan barang yang diserahterimakan.',
                'items' => [
                    ['key' => 'jumlah_angka', 'tag' => '${jumlah_angka}', 'label' => 'Total Keseluruhan (Angka)', 'example' => '1.500.000'],
                    ['key' => 'jumlah_rupiah', 'tag' => '${jumlah_rupiah}', 'label' => 'Total Keseluruhan (Rp)', 'example' => 'Rp 1.500.000'],
                    ['key' => 'terbilang', 'tag' => '${terbilang}', 'label' => 'Terbilang (Kalimat)', 'example' => 'Satu juta lima ratus ribu rupiah'],
                    ['key' => 'terbilang_title', 'tag' => '${terbilang_title}', 'label' => 'Terbilang (Kapital Awal Kata)', 'example' => 'Satu Juta Lima Ratus Ribu Rupiah'],
                ],
            ],
            [
                'group' => 'Tabel Rincian Barang (Baris Dinamis)',
                'type' => 'table',
                'description' => 'Letakkan 1 baris contoh di dalam tabel Word; otomatis digandakan sesuai jumlah barang pada BAST.',
                'items' => [
                    ['key' => 'item_no', 'tag' => '${item_no}', 'label' => 'Nomor Urut', 'example' => '1'],
                    ['key' => 'item_nama', 'tag' => '${item_nama}', 'label' => 'Nama Barang', 'example' => 'Kertas HVS A4 70gr'],
                    ['key' => 'item_volume', 'tag' => '${item_volume}', 'label' => 'Jumlah / Volume', 'example' => '10'],
                    ['key' => 'item_satuan', 'tag' => '${item_satuan}', 'label' => 'Satuan', 'example' => 'Rim'],
                    ['key' => 'item_kondisi', 'tag' => '${item_kondisi}', 'label' => 'Kondisi Barang', 'example' => 'Baik'],
                    ['key' => 'item_harga', 'tag' => '${item_harga}', 'label' => 'Harga Satuan (Angka)', 'example' => '55.000'],
                    ['key' => 'item_harga_rupiah', 'tag' => '${item_harga_rupiah}', 'label' => 'Harga Satuan (Rp)', 'example' => 'Rp 55.000'],
                    ['key' => 'item_subtotal', 'tag' => '${item_subtotal}', 'label' => 'Total Harga Baris (Angka)', 'example' => '550.000'],
                    ['key' => 'item_subtotal_rupiah', 'tag' => '${item_subtotal_rupiah}', 'label' => 'Total Harga Baris (Rp)', 'example' => 'Rp 550.000'],
                ],
            ],
            $this->imageVariableCatalogGroup(),
        ];
    }

    /**
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    protected function suratPesananCatalog(): array
    {
        return [
            $this->schoolIdentityCatalogGroup(),
            [
                'group' => 'Nomor & Tanggal Surat Pesanan',
                'type' => 'text',
                'description' => 'Nomor SP, tanggal pesanan, sumber dana varian, dan uraian transaksi.',
                'items' => [
                    ['key' => 'nomor_sp', 'tag' => '${nomor_sp}', 'label' => 'Nomor Surat Pesanan', 'example' => '001/SP/BOSP/2026'],
                    ['key' => 'tanggal_sp', 'tag' => '${tanggal_sp}', 'label' => 'Tanggal Surat Pesanan', 'example' => '15 Maret 2026'],
                    ['key' => 'hari_sp', 'tag' => '${hari_sp}', 'label' => 'Nama Hari SP', 'example' => 'Minggu'],
                    ['key' => 'tanggal_sp_terbilang', 'tag' => '${tanggal_sp_terbilang}', 'label' => 'Tanggal SP (Ejaan Huruf)', 'example' => 'lima belas'],
                    ['key' => 'bulan_sp', 'tag' => '${bulan_sp}', 'label' => 'Nama Bulan SP', 'example' => 'Maret'],
                    ['key' => 'tahun_sp', 'tag' => '${tahun_sp}', 'label' => 'Tahun SP (Angka)', 'example' => '2026'],
                    ['key' => 'tahun_sp_terbilang', 'tag' => '${tahun_sp_terbilang}', 'label' => 'Tahun SP (Ejaan Huruf)', 'example' => 'dua ribu dua puluh enam'],
                    ['key' => 'tahun_anggaran', 'tag' => '${tahun_anggaran}', 'label' => 'Tahun Anggaran', 'example' => '2026'],
                    ['key' => 'sumber_dana', 'tag' => '${sumber_dana}', 'label' => 'Sumber Dana (Varian)', 'example' => 'BOSP Reguler'],
                    ['key' => 'no_bukti', 'tag' => '${no_bukti}', 'label' => 'Nomor Bukti BKU', 'example' => 'BNU01'],
                    ['key' => 'uraian', 'tag' => '${uraian}', 'label' => 'Uraian Transaksi BKU', 'example' => 'Pengadaan ATK Sekolah'],
                ],
            ],
            [
                'group' => 'Pihak Kesatu (Pemesan) & Pengelola Sekolah',
                'type' => 'text',
                'description' => 'Identitas pemesan dari pihak sekolah.',
                'items' => [
                    ['key' => 'pihak_kesatu_nama', 'tag' => '${pihak_kesatu_nama}', 'label' => 'Nama Pihak Kesatu', 'example' => 'Dra. Siti Aminah'],
                    ['key' => 'pihak_kesatu_nip', 'tag' => '${pihak_kesatu_nip}', 'label' => 'NIP Pihak Kesatu', 'example' => '197001011998022001'],
                    ['key' => 'pihak_kesatu_jabatan', 'tag' => '${pihak_kesatu_jabatan}', 'label' => 'Jabatan Pihak Kesatu', 'example' => 'Kepala Sekolah'],
                    ['key' => 'pihak_kesatu_instansi', 'tag' => '${pihak_kesatu_instansi}', 'label' => 'Instansi Pihak Kesatu', 'example' => 'SDN 1 Nusantara'],
                    ['key' => 'pihak_kesatu_alamat', 'tag' => '${pihak_kesatu_alamat}', 'label' => 'Alamat Pihak Kesatu', 'example' => 'Jl. Pendidikan No. 10'],
                    ['key' => 'kepala_sekolah', 'tag' => '${kepala_sekolah}', 'label' => 'Nama Kepala Sekolah', 'example' => 'Dra. Siti Aminah'],
                    ['key' => 'label_nip_kepala_sekolah', 'tag' => '${label_nip_kepala_sekolah}', 'label' => 'Jenis Identitas KS (NIP/NIY/NUPTK)', 'example' => 'NIP'],
                    ['key' => 'nip_kepala_sekolah', 'tag' => '${nip_kepala_sekolah}', 'label' => 'NIP/NIY/NUPTK Kepala Sekolah', 'example' => '197001011998022001'],
                    ['key' => 'nip_kepala_sekolah_lengkap', 'tag' => '${nip_kepala_sekolah_lengkap}', 'label' => 'Label + Nomor Identitas KS', 'example' => 'NIP. 197001011998022001'],
                    ['key' => 'bendahara', 'tag' => '${bendahara}', 'label' => 'Nama Bendahara', 'example' => 'Budi Santoso, S.Pd'],
                    ['key' => 'label_nip_bendahara', 'tag' => '${label_nip_bendahara}', 'label' => 'Jenis Identitas Bendahara (NIP/NIY/NUPTK)', 'example' => 'NIP'],
                    ['key' => 'nip_bendahara', 'tag' => '${nip_bendahara}', 'label' => 'NIP/NIY/NUPTK Bendahara', 'example' => '198505122010011005'],
                    ['key' => 'nip_bendahara_lengkap', 'tag' => '${nip_bendahara_lengkap}', 'label' => 'Label + Nomor Identitas Bendahara', 'example' => 'NIP. 198505122010011005'],
                    ['key' => 'komite', 'tag' => '${komite}', 'label' => 'Nama Ketua Komite', 'example' => 'H. Ahmad Fauzi'],
                ],
            ],
            [
                'group' => 'Pihak Kedua (Penyedia / Toko)',
                'type' => 'text',
                'description' => 'Identitas perusahaan / toko penyedia barang atau jasa.',
                'items' => [
                    ['key' => 'pihak_kedua_nama_perusahaan', 'tag' => '${pihak_kedua_nama_perusahaan}', 'label' => 'Nama Perusahaan / Toko', 'example' => 'CV. Sumber Makmur'],
                    ['key' => 'pihak_kedua_penanggung_jawab', 'tag' => '${pihak_kedua_penanggung_jawab}', 'label' => 'Penanggung Jawab Penyedia', 'example' => 'Hendra Wijaya'],
                    ['key' => 'pihak_kedua_alamat', 'tag' => '${pihak_kedua_alamat}', 'label' => 'Alamat Perusahaan / Toko', 'example' => 'Jl. Merdeka No. 45'],
                    ['key' => 'pihak_kedua_npwp', 'tag' => '${pihak_kedua_npwp}', 'label' => 'NPWP Penyedia', 'example' => '01.234.567.8-901.000'],
                    ['key' => 'pihak_kedua_platform', 'tag' => '${pihak_kedua_platform}', 'label' => 'Platform Pengadaan (SIPLah dll.)', 'example' => 'SIPLah Blibli'],
                ],
            ],
            [
                'group' => 'Syarat, Ketentuan & Total',
                'type' => 'text',
                'description' => 'Ketentuan pengiriman, kondisi barang, pembayaran, dan total nilai pesanan.',
                'items' => [
                    ['key' => 'waktu_pengiriman', 'tag' => '${waktu_pengiriman}', 'label' => 'Waktu Pengiriman', 'example' => 'Maksimal 7 hari kerja setelah SP diterima'],
                    ['key' => 'kondisi_barang', 'tag' => '${kondisi_barang}', 'label' => 'Kondisi Barang', 'example' => 'Baru, tidak cacat, dan sesuai spesifikasi'],
                    ['key' => 'ketentuan_pembayaran', 'tag' => '${ketentuan_pembayaran}', 'label' => 'Ketentuan Pembayaran', 'example' => 'Transfer setelah BAST ditandatangani'],
                    ['key' => 'sumber_dana_sp', 'tag' => '${sumber_dana_sp}', 'label' => 'Keterangan Sumber Dana SP', 'example' => 'Dibebankan pada dana BOSP Reguler TA 2026'],
                    ['key' => 'jumlah_angka', 'tag' => '${jumlah_angka}', 'label' => 'Total Harga (Angka)', 'example' => '1.500.000'],
                    ['key' => 'jumlah_rupiah', 'tag' => '${jumlah_rupiah}', 'label' => 'Total Harga (Rp)', 'example' => 'Rp 1.500.000'],
                    ['key' => 'terbilang', 'tag' => '${terbilang}', 'label' => 'Terbilang (Kalimat)', 'example' => 'Satu juta lima ratus ribu rupiah'],
                    ['key' => 'terbilang_title', 'tag' => '${terbilang_title}', 'label' => 'Terbilang (Kapital Awal Kata)', 'example' => 'Satu Juta Lima Ratus Ribu Rupiah'],
                ],
            ],
            [
                'group' => 'Tabel Rincian Pesanan (Baris Dinamis)',
                'type' => 'table',
                'description' => 'Letakkan 1 baris contoh di dalam tabel Word; otomatis digandakan sesuai jumlah barang pesanan.',
                'items' => [
                    ['key' => 'item_no', 'tag' => '${item_no}', 'label' => 'Nomor Urut', 'example' => '1'],
                    ['key' => 'item_nama', 'tag' => '${item_nama}', 'label' => 'Nama Barang / Jasa', 'example' => 'Kertas HVS A4 70gr'],
                    ['key' => 'item_volume', 'tag' => '${item_volume}', 'label' => 'Jumlah / Volume', 'example' => '10'],
                    ['key' => 'item_satuan', 'tag' => '${item_satuan}', 'label' => 'Satuan', 'example' => 'Rim'],
                    ['key' => 'item_harga', 'tag' => '${item_harga}', 'label' => 'Harga Satuan (Angka)', 'example' => '55.000'],
                    ['key' => 'item_harga_rupiah', 'tag' => '${item_harga_rupiah}', 'label' => 'Harga Satuan (Rp)', 'example' => 'Rp 55.000'],
                    ['key' => 'item_subtotal', 'tag' => '${item_subtotal}', 'label' => 'Total Harga Baris (Angka)', 'example' => '550.000'],
                    ['key' => 'item_subtotal_rupiah', 'tag' => '${item_subtotal_rupiah}', 'label' => 'Total Harga Baris (Rp)', 'example' => 'Rp 550.000'],
                ],
            ],
            $this->imageVariableCatalogGroup(),
        ];
    }

    /**
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    protected function bapCatalog(): array
    {
        return [
            $this->schoolIdentityCatalogGroup(),
            [
                'group' => 'Nomor & Tanggal BAP',
                'type' => 'text',
                'description' => 'Nomor Berita Acara Pembayaran beserta tanggal angka dan ejaan huruf untuk paragraf pembuka.',
                'items' => [
                    ['key' => 'nomor_bap', 'tag' => '${nomor_bap}', 'label' => 'Nomor BAP', 'example' => '007.BAP/IHCS - BOSD/IX/2026'],
                    ['key' => 'tanggal_bap', 'tag' => '${tanggal_bap}', 'label' => 'Tanggal BAP', 'example' => '28 September 2026'],
                    ['key' => 'hari_bap', 'tag' => '${hari_bap}', 'label' => 'Nama Hari BAP', 'example' => 'Senin'],
                    ['key' => 'tanggal_bap_angka', 'tag' => '${tanggal_bap_angka}', 'label' => 'Tanggal BAP (Angka)', 'example' => '28'],
                    ['key' => 'tanggal_bap_terbilang', 'tag' => '${tanggal_bap_terbilang}', 'label' => 'Tanggal BAP (Ejaan Huruf)', 'example' => 'Dua Puluh Delapan'],
                    ['key' => 'bulan_bap', 'tag' => '${bulan_bap}', 'label' => 'Nama Bulan BAP', 'example' => 'September'],
                    ['key' => 'tahun_bap', 'tag' => '${tahun_bap}', 'label' => 'Tahun BAP (Angka)', 'example' => '2026'],
                    ['key' => 'tahun_bap_terbilang', 'tag' => '${tahun_bap_terbilang}', 'label' => 'Tahun BAP (Ejaan Huruf)', 'example' => 'Dua Ribu Dua Puluh Enam'],
                    ['key' => 'tahun_anggaran', 'tag' => '${tahun_anggaran}', 'label' => 'Tahun Anggaran', 'example' => '2026'],
                    ['key' => 'sumber_dana', 'tag' => '${sumber_dana}', 'label' => 'Sumber Dana (Varian)', 'example' => 'BOSP Reguler'],
                    ['key' => 'no_bukti', 'tag' => '${no_bukti}', 'label' => 'Nomor Bukti BKU', 'example' => 'BNU07'],
                ],
            ],
            [
                'group' => 'Pihak Pertama & Pihak Kedua',
                'type' => 'text',
                'description' => 'Identitas Kuasa Pengguna Anggaran / Kepala Sekolah dan penyedia penerima pembayaran.',
                'items' => [
                    ['key' => 'pihak_pertama_nama', 'tag' => '${pihak_pertama_nama}', 'label' => 'Nama Pihak Pertama', 'example' => 'Rizky Adhitya Akbar, S.E'],
                    ['key' => 'pihak_pertama_jenis_id', 'tag' => '${pihak_pertama_jenis_id}', 'label' => 'Label Identitas (NIP/NIY/NUPTK)', 'example' => 'NIY'],
                    ['key' => 'pihak_pertama_nip', 'tag' => '${pihak_pertama_nip}', 'label' => 'Nomor NIP/NIY/NUPTK Pihak Pertama', 'example' => 'IHB - 14012'],
                    ['key' => 'pihak_pertama_jabatan', 'tag' => '${pihak_pertama_jabatan}', 'label' => 'Jabatan Pihak Pertama', 'example' => 'Kepala Sekolah SMP Ibnu Hajar Comprehensive'],
                    ['key' => 'pihak_pertama_alamat', 'tag' => '${pihak_pertama_alamat}', 'label' => 'Alamat Pihak Pertama', 'example' => 'Perum. Balikpapan Dua Blok A1, No. 16A'],
                    ['key' => 'pihak_kedua_nama', 'tag' => '${pihak_kedua_nama}', 'label' => 'Nama Pihak Kedua', 'example' => 'Efendi'],
                    ['key' => 'pihak_kedua_jabatan', 'tag' => '${pihak_kedua_jabatan}', 'label' => 'Jabatan Pihak Kedua', 'example' => 'Direktur'],
                    ['key' => 'pihak_kedua_instansi', 'tag' => '${pihak_kedua_instansi}', 'label' => 'Perusahaan / Instansi Pihak Kedua', 'example' => 'CV. Mitra Edusarana Utama'],
                    ['key' => 'pihak_kedua_alamat', 'tag' => '${pihak_kedua_alamat}', 'label' => 'Alamat Pihak Kedua', 'example' => 'Jl. Cendrawasih No. 74'],
                ],
            ],
            [
                'group' => 'Dasar Pembayaran & Nominal',
                'type' => 'text',
                'description' => 'Referensi Surat Pesanan, Berita Acara Pemeriksaan / BAST, nilai pembayaran, serta terbilang.',
                'items' => [
                    ['key' => 'nomor_sp', 'tag' => '${nomor_sp}', 'label' => 'Nomor Surat Pesanan', 'example' => '007.SP/MEU/IX/2026'],
                    ['key' => 'tanggal_sp', 'tag' => '${tanggal_sp}', 'label' => 'Tanggal Surat Pesanan', 'example' => '13 Oktober 2026'],
                    ['key' => 'uraian_pekerjaan', 'tag' => '${uraian_pekerjaan}', 'label' => 'Uraian Pekerjaan', 'example' => 'Materai 10.000'],
                    ['key' => 'nomor_pemeriksaan', 'tag' => '${nomor_pemeriksaan}', 'label' => 'Nomor BA Pemeriksaan / BAST', 'example' => '007.SHP/MEU/IX/2026'],
                    ['key' => 'tanggal_pemeriksaan', 'tag' => '${tanggal_pemeriksaan}', 'label' => 'Tanggal BA Pemeriksaan', 'example' => '12 Oktober 2026'],
                    ['key' => 'persentase_pekerjaan', 'tag' => '${persentase_pekerjaan}', 'label' => 'Persentase Pekerjaan', 'example' => '100%'],
                    ['key' => 'nama_kegiatan', 'tag' => '${nama_kegiatan}', 'label' => 'Nama Kegiatan', 'example' => 'Kegiatan Biaya Operasional Sekolah'],
                    ['key' => 'nominal', 'tag' => '${nominal}', 'label' => 'Nominal (Angka)', 'example' => '800.000'],
                    ['key' => 'nominal_rupiah', 'tag' => '${nominal_rupiah}', 'label' => 'Nominal (Rp)', 'example' => 'Rp 800.000'],
                    ['key' => 'terbilang', 'tag' => '${terbilang}', 'label' => 'Terbilang', 'example' => 'Delapan Ratus Ribu Rupiah'],
                ],
            ],
            [
                'group' => 'Keterangan Foto Dokumentasi',
                'type' => 'text',
                'description' => 'Teks keterangan untuk masing-masing foto dokumentasi pembayaran (slot 1 s/d 4).',
                'items' => [
                    ['key' => 'foto_dokumentasi_1_keterangan', 'tag' => '${foto_dokumentasi_1_keterangan}', 'label' => 'Keterangan Foto 1', 'example' => 'Foto penyerahan pembayaran'],
                    ['key' => 'foto_dokumentasi_2_keterangan', 'tag' => '${foto_dokumentasi_2_keterangan}', 'label' => 'Keterangan Foto 2', 'example' => 'Bukti transfer / kwitansi'],
                    ['key' => 'foto_dokumentasi_3_keterangan', 'tag' => '${foto_dokumentasi_3_keterangan}', 'label' => 'Keterangan Foto 3', 'example' => 'Barang yang dibayarkan'],
                    ['key' => 'foto_dokumentasi_4_keterangan', 'tag' => '${foto_dokumentasi_4_keterangan}', 'label' => 'Keterangan Foto 4', 'example' => 'Dokumentasi tambahan'],
                ],
            ],
            [
                'group' => 'Tabel Rincian Item (Opsional)',
                'type' => 'table',
                'description' => 'Opsional: letakkan 1 baris contoh dalam tabel jika ingin mencantumkan rincian item BKU.',
                'items' => [
                    ['key' => 'item_no', 'tag' => '${item_no}', 'label' => 'Nomor Urut', 'example' => '1'],
                    ['key' => 'item_nama', 'tag' => '${item_nama}', 'label' => 'Nama Barang / Jasa', 'example' => 'Materai 10.000'],
                    ['key' => 'item_volume', 'tag' => '${item_volume}', 'label' => 'Jumlah / Volume', 'example' => '80'],
                    ['key' => 'item_satuan', 'tag' => '${item_satuan}', 'label' => 'Satuan', 'example' => 'Lembar'],
                    ['key' => 'item_harga', 'tag' => '${item_harga}', 'label' => 'Harga Satuan (Angka)', 'example' => '10.000'],
                    ['key' => 'item_harga_rupiah', 'tag' => '${item_harga_rupiah}', 'label' => 'Harga Satuan (Rp)', 'example' => 'Rp 10.000'],
                    ['key' => 'item_subtotal', 'tag' => '${item_subtotal}', 'label' => 'Total Harga Baris (Angka)', 'example' => '800.000'],
                    ['key' => 'item_subtotal_rupiah', 'tag' => '${item_subtotal_rupiah}', 'label' => 'Total Harga Baris (Rp)', 'example' => 'Rp 800.000'],
                ],
            ],
            $this->imageVariableCatalogGroup(),
            [
                'group' => 'Foto Dokumentasi Pembayaran (Gambar)',
                'type' => 'image',
                'description' => 'Tag gambar foto dokumentasi pembayaran yang diunggah di form BAP (slot 1 s/d 4). Kosong otomatis jika tidak ada foto.',
                'items' => [
                    ['key' => 'foto_dokumentasi_1', 'tag' => '${foto_dokumentasi_1}', 'label' => 'Foto Dokumentasi 1', 'example' => 'Otomatis lebar ~7,4 cm (atau ${foto_dokumentasi_1:8cm})'],
                    ['key' => 'foto_dokumentasi_2', 'tag' => '${foto_dokumentasi_2}', 'label' => 'Foto Dokumentasi 2', 'example' => 'Otomatis lebar ~7,4 cm (atau ${foto_dokumentasi_2:8cm})'],
                    ['key' => 'foto_dokumentasi_3', 'tag' => '${foto_dokumentasi_3}', 'label' => 'Foto Dokumentasi 3', 'example' => 'Otomatis lebar ~7,4 cm (atau ${foto_dokumentasi_3:8cm})'],
                    ['key' => 'foto_dokumentasi_4', 'tag' => '${foto_dokumentasi_4}', 'label' => 'Foto Dokumentasi 4', 'example' => 'Otomatis lebar ~7,4 cm (atau ${foto_dokumentasi_4:8cm})'],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    protected function spkCatalog(): array
    {
        return [
            $this->schoolIdentityCatalogGroup(),
            [
                'group' => 'Identitas & Paket SPK',
                'type' => 'text',
                'description' => 'Nomor, tanggal, nama satuan pendidikan, paket, sumber dana, masa berlaku, dan jadwal kegiatan SPK.',
                'items' => [
                    ['key' => 'nomor_spk', 'tag' => '${nomor_spk}', 'label' => 'Nomor SPK', 'example' => '007.SPK/IHCS-BOSDA/IX/2026'],
                    ['key' => 'tanggal_spk', 'tag' => '${tanggal_spk}', 'label' => 'Tanggal SPK', 'example' => '12 Oktober 2026'],
                    ['key' => 'nama_satuan_pendidikan', 'tag' => '${nama_satuan_pendidikan}', 'label' => 'Nama Satuan Pendidikan', 'example' => 'SMP Ibnu Hajar Comprehensive'],
                    ['key' => 'nama_paket', 'tag' => '${nama_paket}', 'label' => 'Nama Paket', 'example' => 'Pengelolaan Pendidikan Sekolah Menengah'],
                    ['key' => 'uraian_paket', 'tag' => '${uraian_paket}', 'label' => 'Uraian Paket Pekerjaan', 'example' => 'Materai 10.000'],
                    ['key' => 'sumber_dana', 'tag' => '${sumber_dana}', 'label' => 'Sumber Dana', 'example' => 'BOS Daerah'],
                    ['key' => 'keterangan_berlaku', 'tag' => '${keterangan_berlaku}', 'label' => 'Keterangan Masa Berlaku', 'example' => 'SPK ini mulai berlaku efektif...'],
                    ['key' => 'waktu_pelaksana', 'tag' => '${waktu_pelaksana}', 'label' => 'Waktu Pelaksana Kegiatan', 'example' => 'Senin, 12 Oktober 2026'],
                    ['key' => 'waktu_penyelesaian', 'tag' => '${waktu_penyelesaian}', 'label' => 'Waktu Penyelesaian Kegiatan', 'example' => 'Senin, 12 Oktober 2026'],
                    ['key' => 'instruksi_penyedia', 'tag' => '${instruksi_penyedia}', 'label' => 'Instruksi Kepada Penyedia', 'example' => 'Penagihan hanya dapat dilakukan setelah...'],
                    ['key' => 'tahun_anggaran', 'tag' => '${tahun_anggaran}', 'label' => 'Tahun Anggaran', 'example' => '2026'],
                    ['key' => 'no_bukti', 'tag' => '${no_bukti}', 'label' => 'Nomor Bukti BKU', 'example' => 'BNU07'],
                ],
            ],
            [
                'group' => 'Pihak Pertama & Penyedia',
                'type' => 'text',
                'description' => 'Identitas Kuasa Pengguna Anggaran / Kepala Sekolah dan penyedia pelaksana pekerjaan.',
                'items' => [
                    ['key' => 'pihak_pertama_nama', 'tag' => '${pihak_pertama_nama}', 'label' => 'Nama Pihak Pertama', 'example' => 'Rizky Adhitya Akbar, S.E'],
                    ['key' => 'pihak_pertama_jabatan', 'tag' => '${pihak_pertama_jabatan}', 'label' => 'Jabatan Pihak Pertama', 'example' => 'Kepala Sekolah'],
                    ['key' => 'pihak_pertama_instansi', 'tag' => '${pihak_pertama_instansi}', 'label' => 'Instansi Pihak Pertama', 'example' => 'SMP Ibnu Hajar Comprehensive'],
                    ['key' => 'pihak_pertama_nip', 'tag' => '${pihak_pertama_nip}', 'label' => 'Nomor Identitas Pihak Pertama (Opsional)', 'example' => 'IHB - 14012'],
                    ['key' => 'pihak_kedua_nama', 'tag' => '${pihak_kedua_nama}', 'label' => 'Nama Penyedia', 'example' => 'Efendi'],
                    ['key' => 'pihak_kedua_jabatan', 'tag' => '${pihak_kedua_jabatan}', 'label' => 'Jabatan Penyedia', 'example' => 'Direktur'],
                    ['key' => 'pihak_kedua_instansi', 'tag' => '${pihak_kedua_instansi}', 'label' => 'Perusahaan Penyedia', 'example' => 'CV. Mitra Edusarana Utama'],
                ],
            ],
            [
                'group' => 'Nominal, Pajak PMK 131/2024 & Terbilang',
                'type' => 'text',
                'description' => 'Rekapitulasi Sub Total, DPP Nilai Lain, PPN 12%, DPP PPH, Total Harga, dan ejaan Terbilang.',
                'items' => [
                    ['key' => 'sub_total', 'tag' => '${sub_total}', 'label' => 'Sub Total (Angka)', 'example' => '800.000'],
                    ['key' => 'sub_total_rupiah', 'tag' => '${sub_total_rupiah}', 'label' => 'Sub Total (Rp)', 'example' => 'Rp 800.000'],
                    ['key' => 'dpp_nilai_lain', 'tag' => '${dpp_nilai_lain}', 'label' => 'DPP Nilai Lain (Angka)', 'example' => '660.661'],
                    ['key' => 'dpp_nilai_lain_rupiah', 'tag' => '${dpp_nilai_lain_rupiah}', 'label' => 'DPP Nilai Lain (Rp)', 'example' => 'Rp 660.661'],
                    ['key' => 'ppn_12', 'tag' => '${ppn_12}', 'label' => 'PPN 12% (Angka)', 'example' => '79.279'],
                    ['key' => 'ppn_12_rupiah', 'tag' => '${ppn_12_rupiah}', 'label' => 'PPN 12% (Rp)', 'example' => 'Rp 79.279'],
                    ['key' => 'dpp_pph', 'tag' => '${dpp_pph}', 'label' => 'DPP PPH (Angka)', 'example' => '720.721'],
                    ['key' => 'dpp_pph_rupiah', 'tag' => '${dpp_pph_rupiah}', 'label' => 'DPP PPH (Rp)', 'example' => 'Rp 720.721'],
                    ['key' => 'total_harga', 'tag' => '${total_harga}', 'label' => 'Total Harga (Angka)', 'example' => '800.000'],
                    ['key' => 'total_harga_rupiah', 'tag' => '${total_harga_rupiah}', 'label' => 'Total Harga (Rp)', 'example' => 'Rp 800.000'],
                    ['key' => 'terbilang', 'tag' => '${terbilang}', 'label' => 'Terbilang', 'example' => 'Delapan Ratus Ribu Rupiah'],
                ],
            ],
            [
                'group' => 'Tabel Rincian Pekerjaan',
                'type' => 'table',
                'description' => 'Letakkan 1 baris contoh dalam tabel di Word berisi tag item berikut. Baris akan otomatis digandakan sesuai rincian SPK.',
                'items' => [
                    ['key' => 'item_no', 'tag' => '${item_no}', 'label' => 'Nomor Urut', 'example' => '1'],
                    ['key' => 'item_nama', 'tag' => '${item_nama}', 'label' => 'Uraian Barang / Jasa', 'example' => 'Materai'],
                    ['key' => 'item_spesifikasi', 'tag' => '${item_spesifikasi}', 'label' => 'Spesifikasi', 'example' => '10000'],
                    ['key' => 'item_qty', 'tag' => '${item_qty}', 'label' => 'QTY', 'example' => '80'],
                    ['key' => 'item_volume', 'tag' => '${item_volume}', 'label' => 'Volume (Alias QTY)', 'example' => '80'],
                    ['key' => 'item_satuan', 'tag' => '${item_satuan}', 'label' => 'Satuan', 'example' => 'Buah'],
                    ['key' => 'item_harga', 'tag' => '${item_harga}', 'label' => 'Harga Satuan (Angka)', 'example' => '10.000'],
                    ['key' => 'item_harga_rupiah', 'tag' => '${item_harga_rupiah}', 'label' => 'Harga Satuan (Rp)', 'example' => 'Rp 10.000'],
                    ['key' => 'item_subtotal', 'tag' => '${item_subtotal}', 'label' => 'Sub Total Baris (Angka)', 'example' => '800.000'],
                    ['key' => 'item_subtotal_rupiah', 'tag' => '${item_subtotal_rupiah}', 'label' => 'Sub Total Baris (Rp)', 'example' => 'Rp 800.000'],
                ],
            ],
            $this->imageVariableCatalogGroup(),
        ];
    }

    /**
     * @return array<int, array{group: string, type: string, description: string, items: array<int, array{key: string, tag: string, label: string, example: string}>}>
     */
    protected function rekeningKoranCatalog(): array
    {
        return [
            $this->schoolIdentityCatalogGroup(),
            [
                'group' => 'Header Bank, Nasabah & Info Rekening',
                'type' => 'text',
                'description' => 'Identitas bank, nasabah/sekolah, nomor rekening, NPWP, mata uang, periode, dan tanda tangan.',
                'items' => [
                    ['key' => 'nama_bank', 'tag' => '${nama_bank}', 'label' => 'Nama Bank', 'example' => 'BANK PEMBANGUNAN DAERAH'],
                    ['key' => 'kantor_cabang', 'tag' => '${kantor_cabang}', 'label' => 'Kantor Cabang', 'example' => 'KANTOR CABANG CONTOH'],
                    ['key' => 'alamat_bank', 'tag' => '${alamat_bank}', 'label' => 'Alamat Bank', 'example' => 'JL. MERDEKA NO. 10'],
                    ['key' => 'nama_nasabah', 'tag' => '${nama_nasabah}', 'label' => 'Nama Nasabah', 'example' => '12345678 SD NEGERI CONTOH'],
                    ['key' => 'alamat_nasabah', 'tag' => '${alamat_nasabah}', 'label' => 'Alamat Nasabah', 'example' => 'JL. PENDIDIKAN NO. 1'],
                    ['key' => 'nomor_rekening', 'tag' => '${nomor_rekening}', 'label' => 'Nomor Rekening', 'example' => '0000123456789'],
                    ['key' => 'mata_uang', 'tag' => '${mata_uang}', 'label' => 'Mata Uang', 'example' => 'IDR - INDONESIAN RUPIAH'],
                    ['key' => 'npwp', 'tag' => '${npwp}', 'label' => 'NPWP', 'example' => '00.000.000.0-000.000'],
                    ['key' => 'periode', 'tag' => '${periode}', 'label' => 'Periode Rekening Koran', 'example' => '01/01/2026 s.d 30/11/2026'],
                    ['key' => 'tahun_anggaran', 'tag' => '${tahun_anggaran}', 'label' => 'Tahun Anggaran', 'example' => '2026'],
                    ['key' => 'sumber_dana', 'tag' => '${sumber_dana}', 'label' => 'Sumber Dana (Varian)', 'example' => 'BOSP Reguler'],
                    ['key' => 'kota_cetak', 'tag' => '${kota_cetak}', 'label' => 'Kota Cetak', 'example' => 'KOTA CONTOH'],
                    ['key' => 'tanggal_cetak', 'tag' => '${tanggal_cetak}', 'label' => 'Tanggal Cetak', 'example' => '30 November 2026'],
                    ['key' => 'nama_penandatangan', 'tag' => '${nama_penandatangan}', 'label' => 'Nama Penandatangan', 'example' => 'NAMA PEJABAT BANK'],
                    ['key' => 'jabatan_penandatangan', 'tag' => '${jabatan_penandatangan}', 'label' => 'Jabatan Penandatangan', 'example' => 'Kepala Cabang'],
                ],
            ],
            [
                'group' => 'Ringkasan Saldo & Mutasi',
                'type' => 'text',
                'description' => 'Saldo awal, total mutasi debet/kredit, dan saldo akhir.',
                'items' => [
                    ['key' => 'saldo_awal', 'tag' => '${saldo_awal}', 'label' => 'Saldo Awal', 'example' => '0.00'],
                    ['key' => 'total_mutasi_debet', 'tag' => '${total_mutasi_debet}', 'label' => 'Total Mutasi Debet', 'example' => '101,446,160.00'],
                    ['key' => 'total_mutasi_kredit', 'tag' => '${total_mutasi_kredit}', 'label' => 'Total Mutasi Kredit', 'example' => '106,277,461.00'],
                    ['key' => 'saldo_akhir', 'tag' => '${saldo_akhir}', 'label' => 'Saldo Akhir', 'example' => '4,831,301.00'],
                    ['key' => 'saldo_akhir_dk', 'tag' => '${saldo_akhir_dk}', 'label' => 'D/K Saldo Akhir', 'example' => 'K'],
                ],
            ],
            [
                'group' => 'Tabel Mutasi Rekening Koran',
                'type' => 'table',
                'description' => 'Letakkan 1 baris contoh berisi tag item mutasi berikut. Baris akan otomatis digandakan.',
                'items' => [
                    ['key' => 'item_no', 'tag' => '${item_no}', 'label' => 'No Urut', 'example' => '1'],
                    ['key' => 'item_tanggal', 'tag' => '${item_tanggal}', 'label' => 'Tgl Transaksi', 'example' => '20/01/2026'],
                    ['key' => 'item_no_arsip', 'tag' => '${item_no_arsip}', 'label' => 'No. Arsip', 'example' => '52jUxNTg5MQ'],
                    ['key' => 'item_kode', 'tag' => '${item_kode}', 'label' => 'Kode', 'example' => '299'],
                    ['key' => 'item_keterangan', 'tag' => '${item_keterangan}', 'label' => 'Keterangan', 'example' => 'BRINIDJA SPAN 20260120'],
                    ['key' => 'item_debet', 'tag' => '${item_debet}', 'label' => 'Mutasi Debet', 'example' => '6,984.00'],
                    ['key' => 'item_kredit', 'tag' => '${item_kredit}', 'label' => 'Mutasi Kredit', 'example' => '53,110,000.00'],
                    ['key' => 'item_saldo', 'tag' => '${item_saldo}', 'label' => 'Saldo Baris', 'example' => '53,110,000.00'],
                    ['key' => 'item_dk', 'tag' => '${item_dk}', 'label' => 'D/K Baris', 'example' => 'K'],
                    ['key' => 'item_user_id', 'tag' => '${item_user_id}', 'label' => 'UserId', 'example' => 'skngw'],
                    ['key' => 'item_cab_lok', 'tag' => '${item_cab_lok}', 'label' => 'Cab Lok', 'example' => '000'],
                ],
            ],
            $this->imageVariableCatalogGroup(),
            [
                'group' => 'Logo Bank (Gambar)',
                'type' => 'image',
                'description' => 'Tag gambar logo bank yang diunggah pada form Rekening Koran (opsional).',
                'items' => [
                    ['key' => 'logo_bank', 'tag' => '${logo_bank}', 'label' => 'Logo Bank', 'example' => 'Otomatis lebar ~2,6 cm (atau ${logo_bank:3cm})'],
                ],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Payload Builders
    // -------------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    protected function baseSchoolText(?object $sekolah): array
    {
        return [
            'nama_sekolah' => (string) ($sekolah?->nama_sekolah ?? '-'),
            'npsn' => (string) ($sekolah?->npsn ?? '-'),
            'alamat_sekolah' => (string) ($sekolah?->alamat ?? '-'),
            'kelurahan_desa' => (string) ($sekolah?->kelurahan_desa ?? '-'),
            'kecamatan' => (string) ($sekolah?->kecamatan ?? '-'),
            'kabupaten_kota' => (string) ($sekolah?->kabupaten_kota ?? '-'),
            'provinsi' => (string) ($sekolah?->provinsi ?? '-'),
            'status_sekolah' => (string) ($sekolah?->status_sekolah ?? '-'),
            'jenjang_sekolah' => (string) ($sekolah?->jenjang_sekolah ?? '-'),
        ];
    }

    /**
     * @return array<string, ?string>
     */
    protected function baseSchoolImages(?object $sekolah): array
    {
        return [
            'kop_surat' => $this->resolvePublicImagePath($sekolah?->kop_surat),
            'logo_sekolah' => $this->resolvePublicImagePath($sekolah?->logo_sekolah),
            'logo_daerah' => $this->resolvePublicImagePath($sekolah?->logo_daerah),
        ];
    }

    /**
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    protected function buildTandaTerimaVariables(Model $tandaTerima, string $variant): array
    {
        $sekolah = $tandaTerima->sekolah ?? $tandaTerima->penganggaran?->sekolah ?? SekolahProfile::first();
        $penganggaran = $tandaTerima->penganggaran;
        $bku = $tandaTerima->bukuKasUmum;
        $kodeKegiatan = $tandaTerima->kodeKegiatan;
        $rekening = $tandaTerima->rekeningBelanja;

        $parsedKode = $this->parseKodeKegiatan($kodeKegiatan);
        $totalAmount = (float) ($bku?->total_transaksi_kotor ?? 0);
        if ($totalAmount <= 0) {
            $totalAmount = $this->calculateTotalFromUraianDetails($bku);
        }

        $pajakData = $this->klasifikasiPajak($bku, $totalAmount);
        $ppn = (float) ($pajakData['ppn'] ?? 0);
        $pph = (float) ($pajakData['pph'] ?? 0);
        $pb1 = (float) ($pajakData['pb1'] ?? 0);
        $potonganPajak = $ppn + $pph + $pb1;
        $jumlahDiterima = max(0, $totalAmount - $potonganPajak);

        $terbilangBruto = $this->convertToText($totalAmount);
        $terbilangDiterima = $this->convertToText($jumlahDiterima);

        $tanggalRaw = $bku?->tanggal_transaksi;
        $tanggalObj = $tanggalRaw ? Carbon::parse($tanggalRaw) : null;
        $bulanIndo = $tanggalObj ? $this->formatBulanIndonesia($tanggalObj->format('F')) : '-';
        $tanggalTransaksi = $tanggalObj ? "{$tanggalObj->format('d')} {$bulanIndo} {$tanggalObj->format('Y')}" : '-';
        $tanggalLunas = $tanggalObj ? "Lunas Bayar, {$tanggalTransaksi}" : '-';
        $tahap = $tanggalObj ? ($tanggalObj->month <= 6 ? 'THP-I' : 'THP-II') : '-';

        $uraianUtama = trim((string) ($bku?->uraian_opsional ?? '')) !== ''
            ? (string) $bku->uraian_opsional
            : (string) ($bku?->uraian ?? '-');

        $penerima = trim((string) (
            $bku?->nama_penerima_pembayaran
            ?: $bku?->nama_toko
            ?: $bku?->penerima
            ?: ''
        ));
        if ($penerima === '') {
            $penerima = '-';
        }

        $uraianDetails = $bku?->uraianDetails ?? collect();
        $firstDetail = $uraianDetails->first();
        $mainVolume = $firstDetail ? $this->formatVolume((float) ($firstDetail->volume ?? 1)) : '1';
        $mainSatuan = (string) ($firstDetail?->satuan ?: '-');
        $mainHarga = (float) ($firstDetail?->harga_satuan ?? $totalAmount);

        $text = array_merge($this->baseSchoolText($sekolah), [
            // Anggaran & Kode
            'tahun_anggaran' => (string) ($penganggaran?->tahun_anggaran ?? '-'),
            'sumber_dana' => VariantConfig::title($variant),
            'tahap' => $tahap,
            'no_bukti' => (string) ($bku?->id_transaksi ?: 'TT-'.$tandaTerima->getKey()),
            'kode_kegiatan' => (string) $parsedKode['kode_full'],
            'kode_program' => (string) $parsedKode['kode_program'],
            'program' => (string) $parsedKode['program'],
            'kode_sub_program' => (string) $parsedKode['kode_sub_program'],
            'sub_program' => (string) $parsedKode['sub_program'],
            'uraian_kegiatan' => (string) $parsedKode['uraian'],
            'kode_rekening' => (string) ($rekening?->kode_rekening ?? '-'),
            'rincian_objek' => (string) ($rekening?->rincian_objek ?? '-'),

            // Transaksi, Honor & Pajak
            'uraian' => $uraianUtama,
            'uraian_bku' => (string) ($bku?->uraian ?? '-'),
            'penerima' => $penerima,
            'volume' => $mainVolume,
            'satuan' => $mainSatuan,
            'harga_satuan' => $this->formatNumber($mainHarga),
            'harga_satuan_rupiah' => $this->formatRupiah($mainHarga),
            'jumlah_angka' => $this->formatNumber($totalAmount),
            'jumlah_rupiah' => $this->formatRupiah($totalAmount),
            'ppn' => $this->formatRupiah($ppn),
            'pph' => $this->formatRupiah($pph),
            'pb1' => $this->formatRupiah($pb1),
            'potongan_pajak' => $potonganPajak > 0 ? $this->formatRupiah($potonganPajak) : '-',
            'potongan_pajak_angka' => $this->formatNumber($potonganPajak),
            'jumlah_diterima' => $this->formatNumber($jumlahDiterima),
            'jumlah_diterima_rupiah' => $this->formatRupiah($jumlahDiterima),
            'terbilang' => $terbilangBruto,
            'terbilang_title' => ucwords(strtolower($terbilangBruto)),
            'terbilang_diterima' => $terbilangDiterima,
            'terbilang_diterima_title' => ucwords(strtolower($terbilangDiterima)),
            'tanggal_transaksi' => $tanggalTransaksi,
            'tanggal_lunas' => $tanggalLunas,
            'bulan_transaksi' => $bulanIndo,

            // Penanggung Jawab
            'kepala_sekolah' => (string) ($penganggaran?->kepala_sekolah ?? '-'),
            'label_nip_kepala_sekolah' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null),
            'nip_kepala_sekolah' => (string) ($penganggaran?->nip_kepala_sekolah ?? '-'),
            'nip_kepala_sekolah_lengkap' => OfficialIdLabel::format($penganggaran?->jenis_nip_kepala_sekolah ?? null, $penganggaran?->nip_kepala_sekolah ?? null),
            'bendahara' => (string) ($penganggaran?->bendahara ?? '-'),
            'label_nip_bendahara' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_bendahara ?? null),
            'nip_bendahara' => (string) ($penganggaran?->nip_bendahara ?? '-'),
            'nip_bendahara_lengkap' => OfficialIdLabel::format($penganggaran?->jenis_nip_bendahara ?? null, $penganggaran?->nip_bendahara ?? null),
            'komite' => (string) ($penganggaran?->komite ?? '-'),
        ]);

        // Baris dinamis (jika >1 uraianDetail, distribusi pajak proporsional atau 100% di baris tunggal)
        $items = [];
        if ($uraianDetails->count() > 0) {
            $detailCount = $uraianDetails->count();
            $sumSubtotals = (float) $uraianDetails->sum(function ($detail) {
                $vol = (float) ($detail->volume ?? 0);
                $harga = (float) ($detail->harga_satuan ?? 0);

                return $this->resolveDetailSubtotal($detail, $vol, $harga);
            });
            $allocatedPajak = 0.0;

            foreach ($uraianDetails->values() as $idx => $detail) {
                $vol = (float) ($detail->volume ?? 0);
                $harga = (float) ($detail->harga_satuan ?? 0);
                $subtotal = $this->resolveDetailSubtotal($detail, $vol, $harga);

                if ($detailCount === 1) {
                    $rowPajak = $potonganPajak;
                } elseif ($idx === $detailCount - 1) {
                    $rowPajak = max(0, $potonganPajak - $allocatedPajak);
                } elseif ($sumSubtotals > 0) {
                    $rowPajak = round(($subtotal / $sumSubtotals) * $potonganPajak);
                    $allocatedPajak += $rowPajak;
                } else {
                    $rowPajak = 0.0;
                }

                $rowBersih = max(0, $subtotal - $rowPajak);

                $items[] = [
                    'item_no' => (string) ($idx + 1),
                    'item_penerima' => $penerima,
                    'item_nama' => (string) ($detail->uraian ?? $uraianUtama),
                    'item_volume' => $this->formatVolume($vol),
                    'item_satuan' => (string) ($detail->satuan ?? '-'),
                    'item_harga' => $this->formatNumber($harga),
                    'item_harga_rupiah' => $this->formatRupiah($harga),
                    'item_subtotal' => $this->formatNumber($subtotal),
                    'item_subtotal_rupiah' => $this->formatRupiah($subtotal),
                    'item_pajak' => $this->formatNumber($rowPajak),
                    'item_pajak_rupiah' => $rowPajak > 0 ? $this->formatRupiah($rowPajak) : '-',
                    'item_bersih' => $this->formatNumber($rowBersih),
                    'item_bersih_rupiah' => $this->formatRupiah($rowBersih),
                ];
            }
        } else {
            $items[] = [
                'item_no' => '1',
                'item_penerima' => $penerima,
                'item_nama' => $uraianUtama,
                'item_volume' => '1',
                'item_satuan' => '-',
                'item_harga' => $this->formatNumber($totalAmount),
                'item_harga_rupiah' => $this->formatRupiah($totalAmount),
                'item_subtotal' => $this->formatNumber($totalAmount),
                'item_subtotal_rupiah' => $this->formatRupiah($totalAmount),
                'item_pajak' => $this->formatNumber($potonganPajak),
                'item_pajak_rupiah' => $potonganPajak > 0 ? $this->formatRupiah($potonganPajak) : '-',
                'item_bersih' => $this->formatNumber($jumlahDiterima),
                'item_bersih_rupiah' => $this->formatRupiah($jumlahDiterima),
            ];
        }

        return [
            'text' => $text,
            'items' => $items,
            'images' => $this->baseSchoolImages($sekolah),
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];
    }

    /**
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    protected function buildBastVariables(Model $bast, string $variant): array
    {
        $sekolah = $bast->sekolah ?? $bast->penganggaran?->sekolah ?? SekolahProfile::first();
        $penganggaran = $bast->penganggaran;
        $bku = $bast->bukuKasUmum;

        $totalAmount = $this->calculateTotalFromUraianDetails($bku);
        $terbilang = $this->convertToText($totalAmount);

        $tanggalRaw = $bast->tanggal_bast ?: $bku?->tanggal_transaksi;
        $tanggalObj = $tanggalRaw ? Carbon::parse($tanggalRaw) : null;
        $hariIndo = $tanggalObj ? $this->formatHariIndonesia($tanggalObj->format('l')) : '________';
        $tglAngka = $tanggalObj ? (int) $tanggalObj->format('j') : 0;
        $tglTerbilang = $tanggalObj ? $this->convertNumberToWords($tglAngka) : '________';
        $bulanIndo = $tanggalObj ? $this->formatBulanIndonesia($tanggalObj->format('F')) : '________';
        $tahunAngka = $tanggalObj ? (int) $tanggalObj->format('Y') : 0;
        $tahunTerbilang = $tanggalObj ? $this->convertNumberToWords($tahunAngka) : '________';
        $tanggalBast = $tanggalObj ? "{$tanggalObj->format('d')} {$bulanIndo} {$tanggalObj->format('Y')}" : '-';
        $tanggalLengkap = $tanggalObj
            ? "{$hariIndo} tanggal {$tglTerbilang} bulan {$bulanIndo} tahun {$tahunTerbilang}"
            : '________ tanggal ________ bulan ________ tahun ________';

        $uraianUtama = trim((string) ($bku?->uraian_opsional ?? '')) !== ''
            ? (string) $bku->uraian_opsional
            : (string) ($bku?->uraian ?? '-');

        $text = array_merge($this->extractRecordCustomVariables($bast), $this->baseSchoolText($sekolah), [
            'nomor_bast' => (string) ($bast->nomor_bast ?: '-'),
            'tanggal_bast' => $tanggalBast,
            'hari_bast' => $hariIndo,
            'tanggal_bast_angka' => $tanggalObj ? (string) $tglAngka : '-',
            'tanggal_bast_terbilang' => $tglTerbilang,
            'bulan_bast' => $bulanIndo,
            'tahun_bast' => $tanggalObj ? (string) $tahunAngka : '-',
            'tahun_bast_terbilang' => $tahunTerbilang,
            'tanggal_bast_lengkap' => $tanggalLengkap,
            'tahun_anggaran' => (string) ($penganggaran?->tahun_anggaran ?? '-'),
            'sumber_dana' => VariantConfig::title($variant),
            'no_bukti' => (string) ($bku?->id_transaksi ?: 'BAST-'.$bast->getKey()),
            'uraian' => $uraianUtama,

            'pihak_pertama_nama' => (string) ($bast->pihak_pertama_nama ?: '-'),
            'pihak_pertama_jabatan' => (string) ($bast->pihak_pertama_jabatan ?: '-'),
            'pihak_pertama_instansi' => (string) ($bast->pihak_pertama_instansi ?: '-'),
            'pihak_pertama_alamat' => (string) ($bast->pihak_pertama_alamat ?: '-'),

            'pihak_kedua_nama' => (string) ($bast->pihak_kedua_nama ?: '-'),
            'pihak_kedua_jabatan' => (string) ($bast->pihak_kedua_jabatan ?: '-'),
            'pihak_kedua_instansi' => (string) ($bast->pihak_kedua_instansi ?: '-'),
            'pihak_kedua_alamat' => (string) ($bast->pihak_kedua_alamat ?: '-'),

            'kepala_sekolah' => (string) ($penganggaran?->kepala_sekolah ?? '-'),
            'label_nip_kepala_sekolah' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null),
            'nip_kepala_sekolah' => (string) ($penganggaran?->nip_kepala_sekolah ?? '-'),
            'nip_kepala_sekolah_lengkap' => OfficialIdLabel::format($penganggaran?->jenis_nip_kepala_sekolah ?? null, $penganggaran?->nip_kepala_sekolah ?? null),
            'bendahara' => (string) ($penganggaran?->bendahara ?? '-'),
            'label_nip_bendahara' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_bendahara ?? null),
            'nip_bendahara' => (string) ($penganggaran?->nip_bendahara ?? '-'),
            'nip_bendahara_lengkap' => OfficialIdLabel::format($penganggaran?->jenis_nip_bendahara ?? null, $penganggaran?->nip_bendahara ?? null),
            'komite' => (string) ($penganggaran?->komite ?? '-'),

            'jumlah_angka' => $this->formatNumber($totalAmount),
            'jumlah_rupiah' => $this->formatRupiah($totalAmount),
            'terbilang' => $terbilang,
            'terbilang_title' => ucwords(strtolower($terbilang)),
        ]);

        $items = [];
        $uraianDetails = $bku?->uraianDetails ?? collect();
        if ($uraianDetails->count() > 0) {
            foreach ($uraianDetails->values() as $idx => $detail) {
                $vol = (float) ($detail->volume ?? 0);
                $harga = (float) ($detail->harga_satuan ?? 0);
                $subtotal = $this->resolveDetailSubtotal($detail, $vol, $harga);

                $items[] = [
                    'item_no' => (string) ($idx + 1),
                    'item_nama' => (string) ($detail->uraian ?? '-'),
                    'item_volume' => $this->formatVolume($vol),
                    'item_satuan' => (string) ($detail->satuan ?? '-'),
                    'item_kondisi' => (string) ($detail->kondisi ?: 'Baik'),
                    'item_harga' => $this->formatNumber($harga),
                    'item_harga_rupiah' => $this->formatRupiah($harga),
                    'item_subtotal' => $this->formatNumber($subtotal),
                    'item_subtotal_rupiah' => $this->formatRupiah($subtotal),
                ];
            }
        } else {
            $items[] = [
                'item_no' => '1',
                'item_nama' => $uraianUtama,
                'item_volume' => '1',
                'item_satuan' => 'Paket',
                'item_kondisi' => 'Baik',
                'item_harga' => $this->formatNumber($totalAmount),
                'item_harga_rupiah' => $this->formatRupiah($totalAmount),
                'item_subtotal' => $this->formatNumber($totalAmount),
                'item_subtotal_rupiah' => $this->formatRupiah($totalAmount),
            ];
        }

        return [
            'text' => $text,
            'items' => $items,
            'images' => $this->baseSchoolImages($sekolah),
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];
    }

    /**
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    protected function buildSuratPesananVariables(Model $sp, string $variant): array
    {
        $sekolah = $sp->sekolah ?? $sp->penganggaran?->sekolah ?? SekolahProfile::first();
        $penganggaran = $sp->penganggaran;
        $bku = $sp->bukuKasUmum;

        $totalAmount = $this->calculateTotalFromUraianDetails($bku);
        $terbilang = $this->convertToText($totalAmount);

        $tanggalRaw = $sp->tanggal_sp ?: $bku?->tanggal_transaksi;
        $tanggalObj = $tanggalRaw ? Carbon::parse($tanggalRaw) : null;
        $hariIndo = $tanggalObj ? $this->formatHariIndonesia($tanggalObj->format('l')) : '-';
        $tglTerbilang = $tanggalObj ? $this->convertNumberToWords((int) $tanggalObj->format('j')) : '-';
        $bulanIndo = $tanggalObj ? $this->formatBulanIndonesia($tanggalObj->format('F')) : '-';
        $tahunAngka = $tanggalObj ? (int) $tanggalObj->format('Y') : 0;
        $tahunTerbilang = $tanggalObj ? $this->convertNumberToWords($tahunAngka) : '-';
        $tanggalSp = $tanggalObj ? "{$tanggalObj->format('d')} {$bulanIndo} {$tanggalObj->format('Y')}" : '-';

        $uraianUtama = trim((string) ($bku?->uraian_opsional ?? '')) !== ''
            ? (string) $bku->uraian_opsional
            : (string) ($bku?->uraian ?? '-');

        $sumberDanaVariant = VariantConfig::title($variant);

        $text = array_merge($this->extractRecordCustomVariables($sp), $this->baseSchoolText($sekolah), [
            'nomor_sp' => (string) ($sp->nomor_sp ?: '-'),
            'tanggal_sp' => $tanggalSp,
            'hari_sp' => $hariIndo,
            'tanggal_sp_terbilang' => $tglTerbilang,
            'bulan_sp' => $bulanIndo,
            'tahun_sp' => $tanggalObj ? (string) $tahunAngka : '-',
            'tahun_sp_terbilang' => $tahunTerbilang,
            'tahun_anggaran' => (string) ($penganggaran?->tahun_anggaran ?? '-'),
            'sumber_dana' => $sumberDanaVariant,
            'no_bukti' => (string) ($bku?->id_transaksi ?: 'SP-'.$sp->getKey()),
            'uraian' => $uraianUtama,

            'pihak_kesatu_nama' => (string) ($sp->pihak_kesatu_nama ?: '-'),
            'pihak_kesatu_nip' => (string) ($sp->pihak_kesatu_nip ?: '-'),
            'pihak_kesatu_jabatan' => (string) ($sp->pihak_kesatu_jabatan ?: '-'),
            'pihak_kesatu_instansi' => (string) ($sp->pihak_kesatu_instansi ?: '-'),
            'pihak_kesatu_alamat' => (string) ($sp->pihak_kesatu_alamat ?: '-'),

            'pihak_kedua_nama_perusahaan' => (string) ($sp->pihak_kedua_nama_perusahaan ?: '-'),
            'pihak_kedua_penanggung_jawab' => (string) ($sp->pihak_kedua_penanggung_jawab ?: '-'),
            'pihak_kedua_alamat' => (string) ($sp->pihak_kedua_alamat ?: '-'),
            'pihak_kedua_npwp' => (string) ($sp->pihak_kedua_npwp ?: '-'),
            'pihak_kedua_platform' => (string) ($sp->pihak_kedua_platform ?: '-'),

            'waktu_pengiriman' => (string) ($sp->waktu_pengiriman ?: 'Barang harus dikirimkan selambat-lambatnya setelah Surat Pesanan ini disetujui.'),
            'kondisi_barang' => (string) ($sp->kondisi_barang ?: 'Barang yang dikirim harus dalam keadaan baru, tidak cacat, dan sesuai dengan spesifikasi yang tertera. PIHAK KESATU berhak menolak barang yang tidak sesuai.'),
            'ketentuan_pembayaran' => (string) ($sp->ketentuan_pembayaran ?: 'Pembayaran akan ditransfer ke rekening PIHAK KEDUA setelah seluruh barang diterima dengan baik yang dibuktikan dengan penandatanganan Berita Acara Serah Terima (BAST).'),
            'sumber_dana_sp' => (string) ($sp->sumber_dana ?: "Pembiayaan pengadaan barang ini dibebankan pada dana {$sumberDanaVariant}."),

            'kepala_sekolah' => (string) ($penganggaran?->kepala_sekolah ?? '-'),
            'label_nip_kepala_sekolah' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null),
            'nip_kepala_sekolah' => (string) ($penganggaran?->nip_kepala_sekolah ?? '-'),
            'nip_kepala_sekolah_lengkap' => OfficialIdLabel::format($penganggaran?->jenis_nip_kepala_sekolah ?? null, $penganggaran?->nip_kepala_sekolah ?? null),
            'bendahara' => (string) ($penganggaran?->bendahara ?? '-'),
            'label_nip_bendahara' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_bendahara ?? null),
            'nip_bendahara' => (string) ($penganggaran?->nip_bendahara ?? '-'),
            'nip_bendahara_lengkap' => OfficialIdLabel::format($penganggaran?->jenis_nip_bendahara ?? null, $penganggaran?->nip_bendahara ?? null),
            'komite' => (string) ($penganggaran?->komite ?? '-'),

            'jumlah_angka' => $this->formatNumber($totalAmount),
            'jumlah_rupiah' => $this->formatRupiah($totalAmount),
            'terbilang' => $terbilang,
            'terbilang_title' => ucwords(strtolower($terbilang)),
        ]);

        $items = [];
        $uraianDetails = $bku?->uraianDetails ?? collect();
        if ($uraianDetails->count() > 0) {
            foreach ($uraianDetails->values() as $idx => $detail) {
                $vol = (float) ($detail->volume ?? 0);
                $harga = (float) ($detail->harga_satuan ?? 0);
                $subtotal = $this->resolveDetailSubtotal($detail, $vol, $harga);

                $items[] = [
                    'item_no' => (string) ($idx + 1),
                    'item_nama' => (string) ($detail->uraian ?? '-'),
                    'item_volume' => $this->formatVolume($vol),
                    'item_satuan' => (string) ($detail->satuan ?? '-'),
                    'item_harga' => $this->formatNumber($harga),
                    'item_harga_rupiah' => $this->formatRupiah($harga),
                    'item_subtotal' => $this->formatNumber($subtotal),
                    'item_subtotal_rupiah' => $this->formatRupiah($subtotal),
                ];
            }
        } else {
            $items[] = [
                'item_no' => '1',
                'item_nama' => $uraianUtama,
                'item_volume' => '1',
                'item_satuan' => 'Paket',
                'item_harga' => $this->formatNumber($totalAmount),
                'item_harga_rupiah' => $this->formatRupiah($totalAmount),
                'item_subtotal' => $this->formatNumber($totalAmount),
                'item_subtotal_rupiah' => $this->formatRupiah($totalAmount),
            ];
        }

        return [
            'text' => $text,
            'items' => $items,
            'images' => $this->baseSchoolImages($sekolah),
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];
    }

    /**
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    protected function buildBapVariables(Model $bap, string $variant): array
    {
        $sekolah = $bap->sekolah ?? $bap->penganggaran?->sekolah ?? SekolahProfile::first();
        $penganggaran = $bap->penganggaran;
        $bku = $bap->bukuKasUmum;

        $totalAmount = $bap->nominal !== null ? (float) $bap->nominal : $this->calculateTotalFromUraianDetails($bku);
        $terbilang = ucwords(strtolower($this->convertToText($totalAmount)));

        $tanggalRaw = $bap->tanggal_bap ?: $bku?->tanggal_transaksi;
        $tanggalObj = $tanggalRaw ? Carbon::parse($tanggalRaw) : null;
        $hariIndo = $tanggalObj ? $this->formatHariIndonesia($tanggalObj->format('l')) : '-';
        $tglAngka = $tanggalObj ? (int) $tanggalObj->format('j') : 0;
        $tglTerbilang = $tanggalObj ? ucwords(strtolower($this->convertNumberToWords($tglAngka))) : '-';
        $bulanIndo = $tanggalObj ? $this->formatBulanIndonesia($tanggalObj->format('F')) : '-';
        $tahunAngka = $tanggalObj ? (int) $tanggalObj->format('Y') : 0;
        $tahunTerbilang = $tanggalObj ? ucwords(strtolower($this->convertNumberToWords($tahunAngka))) : '-';
        $tanggalBapFormatted = $tanggalObj ? "{$tanggalObj->format('d')} {$bulanIndo} {$tanggalObj->format('Y')}" : '-';

        $tglSpObj = $bap->tanggal_sp ? Carbon::parse($bap->tanggal_sp) : null;
        $tanggalSpFormatted = $tglSpObj ? $tglSpObj->format('d').' '.$this->formatBulanIndonesia($tglSpObj->format('F')).' '.$tglSpObj->format('Y') : '-';

        $tglPeriksaObj = $bap->tanggal_pemeriksaan ? Carbon::parse($bap->tanggal_pemeriksaan) : null;
        $tanggalPeriksaFormatted = $tglPeriksaObj ? $tglPeriksaObj->format('d').' '.$this->formatBulanIndonesia($tglPeriksaObj->format('F')).' '.$tglPeriksaObj->format('Y') : '-';

        $uraianUtama = trim((string) ($bap->uraian_pekerjaan ?? '')) !== ''
            ? (string) $bap->uraian_pekerjaan
            : (trim((string) ($bku?->uraian_opsional ?? '')) !== '' ? (string) $bku->uraian_opsional : (string) ($bku?->uraian ?? '-'));

        $fotos = is_array($bap->foto_dokumentasi) ? array_values($bap->foto_dokumentasi) : [];
        $fotoTextVars = [];
        $fotoImages = [];
        for ($i = 1; $i <= 4; $i++) {
            $fotoItem = $fotos[$i - 1] ?? null;
            $fotoPath = is_array($fotoItem) ? ($fotoItem['path'] ?? null) : null;
            $fotoCaption = is_array($fotoItem) ? trim((string) ($fotoItem['caption'] ?? '')) : '';
            $fotoTextVars["foto_dokumentasi_{$i}_keterangan"] = $fotoCaption;
            $fotoImages["foto_dokumentasi_{$i}"] = $this->resolvePublicImagePath(is_string($fotoPath) ? $fotoPath : null);
        }

        $text = array_merge(
            $this->extractRecordCustomVariables($bap),
            $this->baseSchoolText($sekolah),
            $fotoTextVars,
            [
                'nomor_bap' => (string) ($bap->nomor_bap ?: '-'),
                'tanggal_bap' => $tanggalBapFormatted,
                'hari_bap' => $hariIndo,
                'tanggal_bap_angka' => $tglAngka > 0 ? (string) $tglAngka : '-',
                'tanggal_bap_terbilang' => $tglTerbilang,
                'bulan_bap' => $bulanIndo,
                'tahun_bap' => $tahunAngka > 0 ? (string) $tahunAngka : '-',
                'tahun_bap_terbilang' => $tahunTerbilang,
                'tahun_anggaran' => (string) ($penganggaran?->tahun_anggaran ?? '-'),
                'sumber_dana' => VariantConfig::title($variant),
                'no_bukti' => (string) ($bku?->id_transaksi ?: 'BAP-'.$bap->getKey()),

                'pihak_pertama_nama' => (string) ($bap->pihak_pertama_nama ?: '-'),
                'pihak_pertama_jenis_id' => OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null),
                'pihak_pertama_nip' => (string) ($bap->pihak_pertama_nip ?: '-'),
                'pihak_pertama_jabatan' => (string) ($bap->pihak_pertama_jabatan ?: 'Kepala Sekolah'),
                'pihak_pertama_alamat' => (string) ($bap->pihak_pertama_alamat ?: '-'),

                'pihak_kedua_nama' => (string) ($bap->pihak_kedua_nama ?: '-'),
                'pihak_kedua_jabatan' => (string) ($bap->pihak_kedua_jabatan ?: '-'),
                'pihak_kedua_instansi' => (string) ($bap->pihak_kedua_instansi ?: '-'),
                'pihak_kedua_alamat' => (string) ($bap->pihak_kedua_alamat ?: '-'),

                'nomor_sp' => (string) ($bap->nomor_sp ?: '-'),
                'tanggal_sp' => $tanggalSpFormatted,
                'uraian_pekerjaan' => $uraianUtama,

                'nomor_pemeriksaan' => (string) ($bap->nomor_pemeriksaan ?: '-'),
                'tanggal_pemeriksaan' => $tanggalPeriksaFormatted,
                'persentase_pekerjaan' => (string) ($bap->persentase_pekerjaan ?: '100%'),
                'nama_kegiatan' => (string) ($bap->nama_kegiatan ?: 'Kegiatan Biaya Operasional Sekolah'),

                'nominal' => $this->formatNumber($totalAmount),
                'nominal_rupiah' => $this->formatRupiah($totalAmount),
                'terbilang' => $terbilang,
            ]
        );

        $items = [];
        $uraianDetails = $bku?->uraianDetails ?? collect();
        if ($uraianDetails->count() > 0) {
            foreach ($uraianDetails->values() as $idx => $detail) {
                $vol = (float) ($detail->volume ?? 0);
                $harga = (float) ($detail->harga_satuan ?? 0);
                $subtotal = $this->resolveDetailSubtotal($detail, $vol, $harga);

                $items[] = [
                    'item_no' => (string) ($idx + 1),
                    'item_nama' => (string) ($detail->uraian ?? '-'),
                    'item_volume' => $this->formatVolume($vol),
                    'item_satuan' => (string) ($detail->satuan ?? '-'),
                    'item_harga' => $this->formatNumber($harga),
                    'item_harga_rupiah' => $this->formatRupiah($harga),
                    'item_subtotal' => $this->formatNumber($subtotal),
                    'item_subtotal_rupiah' => $this->formatRupiah($subtotal),
                ];
            }
        } else {
            $items[] = [
                'item_no' => '1',
                'item_nama' => $uraianUtama,
                'item_volume' => '1',
                'item_satuan' => 'Paket',
                'item_harga' => $this->formatNumber($totalAmount),
                'item_harga_rupiah' => $this->formatRupiah($totalAmount),
                'item_subtotal' => $this->formatNumber($totalAmount),
                'item_subtotal_rupiah' => $this->formatRupiah($totalAmount),
            ];
        }

        return [
            'text' => $text,
            'items' => $items,
            'images' => array_merge($this->baseSchoolImages($sekolah), $fotoImages),
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];
    }

    /**
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    protected function buildSpkVariables(Model $spk, string $variant): array
    {
        $sekolah = $spk->sekolah ?? $spk->penganggaran?->sekolah ?? SekolahProfile::first();
        $penganggaran = $spk->penganggaran;
        $bku = $spk->bukuKasUmum;

        $formatTglIndo = function (mixed $date): string {
            if (! $date) {
                return '-';
            }
            $obj = Carbon::parse($date);

            return $obj->format('d').' '.$this->formatBulanIndonesia($obj->format('F')).' '.$obj->format('Y');
        };
        $formatHariTglIndo = function (mixed $date) use ($formatTglIndo): string {
            if (! $date) {
                return '-';
            }
            $obj = Carbon::parse($date);

            return $this->formatHariIndonesia($obj->format('l')).', '.$formatTglIndo($obj);
        };

        $rawItems = is_array($spk->rincian_items) ? $spk->rincian_items : [];
        $items = [];
        if ($rawItems !== []) {
            foreach (array_values($rawItems) as $idx => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $qty = max(0.0, (float) ($row['qty'] ?? $row['volume'] ?? 1));
                $harga = max(0.0, (float) ($row['harga_satuan'] ?? 0));
                $subtotal = (float) ($row['subtotal'] ?? round($qty * $harga, 2));
                $qtyFormatted = $this->formatVolume($qty);

                $items[] = [
                    'item_no' => (string) ($idx + 1),
                    'item_nama' => (string) ($row['uraian'] ?? '-'),
                    'item_spesifikasi' => (string) (($row['spesifikasi'] ?? '') !== '' ? $row['spesifikasi'] : '-'),
                    'item_qty' => $qtyFormatted,
                    'item_volume' => $qtyFormatted,
                    'item_satuan' => (string) ($row['satuan'] ?? 'Unit'),
                    'item_harga' => $this->formatNumber($harga),
                    'item_harga_rupiah' => $this->formatRupiah($harga),
                    'item_subtotal' => $this->formatNumber($subtotal),
                    'item_subtotal_rupiah' => $this->formatRupiah($subtotal),
                ];
            }
        } else {
            $uraianDetails = $bku?->uraianDetails ?? collect();
            if ($uraianDetails->count() > 0) {
                foreach ($uraianDetails->values() as $idx => $detail) {
                    $vol = (float) ($detail->volume ?? 0);
                    $harga = (float) ($detail->harga_satuan ?? 0);
                    $subtotal = $this->resolveDetailSubtotal($detail, $vol, $harga);
                    $qtyFormatted = $this->formatVolume($vol);

                    $items[] = [
                        'item_no' => (string) ($idx + 1),
                        'item_nama' => (string) ($detail->uraian ?? '-'),
                        'item_spesifikasi' => '-',
                        'item_qty' => $qtyFormatted,
                        'item_volume' => $qtyFormatted,
                        'item_satuan' => (string) ($detail->satuan ?? '-'),
                        'item_harga' => $this->formatNumber($harga),
                        'item_harga_rupiah' => $this->formatRupiah($harga),
                        'item_subtotal' => $this->formatNumber($subtotal),
                        'item_subtotal_rupiah' => $this->formatRupiah($subtotal),
                    ];
                }
            }
        }

        $subTotal = (float) ($spk->sub_total ?? 0);
        if ($subTotal <= 0 && $bku) {
            $subTotal = $this->calculateTotalFromUraianDetails($bku);
        }
        $tampilkanPajak = (bool) ($spk->tampilkan_pajak ?? true);
        $dppNilaiLain = $tampilkanPajak ? (float) ($spk->dpp_nilai_lain ?? 0) : 0.0;
        $ppn12 = $tampilkanPajak ? (float) ($spk->ppn_12 ?? 0) : 0.0;
        $dppPph = $tampilkanPajak ? (float) ($spk->dpp_pph ?? 0) : 0.0;
        $totalHarga = (float) ($spk->total_harga ?? 0) > 0 ? (float) $spk->total_harga : $subTotal;
        $terbilang = ucwords(strtolower($this->convertToText($totalHarga))).' Rupiah';

        $tanggalSpkRaw = $spk->tanggal_spk ?: $bku?->tanggal_transaksi;
        $uraianPaket = trim((string) ($spk->uraian_paket ?? '')) !== ''
            ? (string) $spk->uraian_paket
            : (trim((string) ($bku?->uraian_opsional ?? '')) !== '' ? (string) $bku->uraian_opsional : (string) ($bku?->uraian ?? '-'));

        $text = array_merge(
            $this->extractRecordCustomVariables($spk),
            $this->baseSchoolText($sekolah),
            [
                'nomor_spk' => (string) ($spk->nomor_spk ?: '-'),
                'tanggal_spk' => $formatTglIndo($tanggalSpkRaw),
                'nama_satuan_pendidikan' => (string) ($spk->nama_satuan_pendidikan ?: ($sekolah?->nama_sekolah ?? '-')),
                'nama_paket' => (string) ($spk->nama_paket ?: ($bku?->kodeKegiatan?->program ?? 'Pengelolaan Pendidikan')),
                'uraian_paket' => $uraianPaket,
                'sumber_dana' => (string) ($spk->sumber_dana ?: VariantConfig::title($variant)),
                'keterangan_berlaku' => (string) ($spk->keterangan_berlaku ?: 'SPK ini mulai berlaku efektif terhitung sejak tanggal di tetapkan dan penyelesaian keseluruhan pekerjaan sebagaimana di maksud dalam SPK ini.'),
                'waktu_pelaksana' => $formatHariTglIndo($spk->waktu_pelaksana ?: $tanggalSpkRaw),
                'waktu_penyelesaian' => $formatHariTglIndo($spk->waktu_penyelesaian ?: $tanggalSpkRaw),
                'instruksi_penyedia' => (string) ($spk->instruksi_penyedia ?: 'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan yang di perintahkan dalam SPK ini dan dibuktikan dengan Surat Hasil Pemeriksaan dan Berita Acara Serah Terima.'),
                'tahun_anggaran' => (string) ($penganggaran?->tahun_anggaran ?? '-'),
                'no_bukti' => (string) ($bku?->id_transaksi ?: 'SPK-'.$spk->getKey()),

                'pihak_pertama_nama' => (string) ($spk->pihak_pertama_nama ?: '-'),
                'pihak_pertama_jabatan' => (string) ($spk->pihak_pertama_jabatan ?: 'Kepala Sekolah'),
                'pihak_pertama_instansi' => (string) ($spk->pihak_pertama_instansi ?: ($sekolah?->nama_sekolah ?? '-')),
                'pihak_pertama_nip' => (string) ($spk->pihak_pertama_nip ?: '-'),

                'pihak_kedua_nama' => (string) ($spk->pihak_kedua_nama ?: '-'),
                'pihak_kedua_jabatan' => (string) ($spk->pihak_kedua_jabatan ?: 'Direktur'),
                'pihak_kedua_instansi' => (string) ($spk->pihak_kedua_instansi ?: '-'),

                'sub_total' => $this->formatNumber($subTotal),
                'sub_total_rupiah' => $this->formatRupiah($subTotal),
                'dpp_nilai_lain' => $this->formatNumber($dppNilaiLain),
                'dpp_nilai_lain_rupiah' => $this->formatRupiah($dppNilaiLain),
                'ppn_12' => $this->formatNumber($ppn12),
                'ppn_12_rupiah' => $this->formatRupiah($ppn12),
                'dpp_pph' => $this->formatNumber($dppPph),
                'dpp_pph_rupiah' => $this->formatRupiah($dppPph),
                'total_harga' => $this->formatNumber($totalHarga),
                'total_harga_rupiah' => $this->formatRupiah($totalHarga),
                'terbilang' => $terbilang,
            ]
        );

        return [
            'text' => $text,
            'items' => $items,
            'images' => $this->baseSchoolImages($sekolah),
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];
    }

    /**
     * @return array{text: array<string, string>, items: array<int, array<string, string>>, images: array<string, ?string>, kop_border: string}
     */
    protected function buildRekeningKoranVariables(Model $rk, string $variant): array
    {
        $sekolah = $rk->sekolah ?? SekolahProfile::first();
        $fmtBankNum = static fn (float $v): string => number_format($v, 2, '.', ',');

        $periodeAwalFmt = $rk->periode_awal ? Carbon::parse($rk->periode_awal)->format('d/m/Y') : '-';
        $periodeAkhirFmt = $rk->periode_akhir ? Carbon::parse($rk->periode_akhir)->format('d/m/Y') : '-';
        $periodeDisplay = ($rk->periode_awal || $rk->periode_akhir)
            ? "{$periodeAwalFmt} s.d {$periodeAkhirFmt}"
            : '-';

        $tglCetakObj = $rk->tanggal_cetak ? Carbon::parse($rk->tanggal_cetak) : null;
        $tglCetakFormatted = $tglCetakObj
            ? $tglCetakObj->format('d').' '.$this->formatBulanIndonesia($tglCetakObj->format('F')).' '.$tglCetakObj->format('Y')
            : '-';

        $items = [];
        $rawItems = is_array($rk->mutasi_items) ? array_values($rk->mutasi_items) : [];
        foreach ($rawItems as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $debet = (float) ($row['mutasi_debet'] ?? 0);
            $kredit = (float) ($row['mutasi_kredit'] ?? 0);
            $saldo = (float) ($row['saldo'] ?? 0);

            $items[] = [
                'item_no' => (string) ($idx + 1),
                'item_tanggal' => (string) ($row['tanggal_transaksi'] ?? '-'),
                'item_no_arsip' => (string) ($row['no_arsip'] ?? ''),
                'item_kode' => (string) ($row['kode'] ?? ''),
                'item_keterangan' => (string) ($row['keterangan'] ?? ''),
                'item_debet' => $debet > 0 ? $fmtBankNum($debet) : '',
                'item_kredit' => $kredit > 0 ? $fmtBankNum($kredit) : '',
                'item_saldo' => $fmtBankNum(abs($saldo)),
                'item_dk' => (string) ($row['dk'] ?? ($saldo >= 0 ? 'K' : 'D')),
                'item_user_id' => (string) ($row['user_id'] ?? ''),
                'item_cab_lok' => (string) ($row['cab_lok'] ?? ''),
            ];
        }

        $text = array_merge(
            $this->extractRecordCustomVariables($rk),
            $this->baseSchoolText($sekolah),
            [
                'nama_bank' => strtoupper((string) ($rk->nama_bank ?: 'BANK')),
                'kantor_cabang' => strtoupper((string) ($rk->kantor_cabang ?: '')),
                'alamat_bank' => strtoupper((string) ($rk->alamat_bank ?: '')),
                'nama_nasabah' => (string) ($rk->nama_nasabah ?: ($sekolah?->nama_sekolah ?? '-')),
                'alamat_nasabah' => (string) ($rk->alamat_nasabah ?: '-'),
                'nomor_rekening' => (string) ($rk->nomor_rekening ?: '-'),
                'mata_uang' => (string) ($rk->mata_uang ?: 'IDR - INDONESIAN RUPIAH'),
                'npwp' => (string) ($rk->npwp ?: '-'),
                'periode' => $periodeDisplay,
                'tahun_anggaran' => (string) ($rk->tahun_anggaran ?: '-'),
                'sumber_dana' => VariantConfig::title($variant),
                'kota_cetak' => strtoupper((string) ($rk->kota_cetak ?: '')),
                'tanggal_cetak' => $tglCetakFormatted,
                'nama_penandatangan' => (string) ($rk->nama_penandatangan ?: ''),
                'jabatan_penandatangan' => (string) ($rk->jabatan_penandatangan ?: ''),
                'saldo_awal' => $fmtBankNum((float) $rk->saldo_awal),
                'total_mutasi_debet' => $fmtBankNum((float) $rk->total_mutasi_debet),
                'total_mutasi_kredit' => $fmtBankNum((float) $rk->total_mutasi_kredit),
                'saldo_akhir' => $fmtBankNum(abs((float) $rk->saldo_akhir)),
                'saldo_akhir_dk' => (string) ($rk->saldo_akhir_dk ?: ((float) $rk->saldo_akhir >= 0 ? 'K' : 'D')),
            ]
        );

        $images = array_merge(
            $this->baseSchoolImages($sekolah),
            [
                'logo_bank' => $this->resolvePublicImagePath(is_string($rk->logo_bank_path) ? $rk->logo_bank_path : null),
            ]
        );

        return [
            'text' => $text,
            'items' => $items,
            'images' => $images,
            'kop_border' => $this->resolveKopBorder($sekolah),
        ];
    }

    /**
     * Ekstrak variabel kustom yang diinput pengguna melalui form BAST / Surat Pesanan / BAP.
     *
     * @return array<string, string>
     */
    protected function extractRecordCustomVariables(Model $record): array
    {
        $raw = $record->custom_variables ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $key => $val) {
            if (! is_string($key)) {
                continue;
            }
            $normalizedKey = trim((string) preg_replace('/^\$\{?|\}?$/', '', $key));
            if ($normalizedKey === '') {
                continue;
            }
            if (is_scalar($val) || $val === null) {
                $result[$normalizedKey] = (string) ($val ?? '');
            }
        }

        return $result;
    }

    /**
     * Pastikan setiap tag kustom di luar katalog sistem (detected_variables.unrecognized)
     * memiliki nilai default '' jika pengguna belum mengisinya di form.
     *
     * @param  array<string, string>  $text
     * @return array<string, string>
     */
    protected function mergeTemplateUnrecognizedDefaults(SpjTemplate $template, array $text): array
    {
        $detected = is_array($template->detected_variables) ? $template->detected_variables : [];
        $unrecognized = is_array($detected['unrecognized'] ?? null) ? $detected['unrecognized'] : [];

        foreach ($unrecognized as $rawKey) {
            if (! is_string($rawKey)) {
                continue;
            }
            $key = trim((string) preg_replace('/^\$\{?|\}?$/', '', $rawKey));
            if ($key !== '' && ! array_key_exists($key, $text)) {
                $text[$key] = '';
            }
        }

        return $text;
    }

    // -------------------------------------------------------------------------
    // Sample .docx Generators
    // -------------------------------------------------------------------------

    protected function generateTandaTerimaSampleDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 700,
            'marginBottom' => 700,
            'marginLeft' => 850,
            'marginRight' => 850,
        ]);

        $section->addText('${kop_surat}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);
        $section->addText('DAFTAR TANDA TERIMA PEMBAYARAN', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('${sumber_dana} Tahun Anggaran ${tahun_anggaran} (${tahap})', ['size' => 10, 'color' => '334155'], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        $metaTable = $section->addTable([
            'borderSize' => 0,
            'borderColor' => 'FFFFFF',
            'cellMargin' => 35,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        foreach ([
            ['Kode Kegiatan', '${kode_kegiatan} - ${sub_program}'],
            ['Kode Rekening', '${kode_rekening} - ${rincian_objek}'],
            ['Uraian', '${uraian}'],
            ['Sumber Dana', '${sumber_dana}'],
        ] as [$label, $val]) {
            $metaTable->addRow();
            $metaTable->addCell(2200)->addText($label, ['bold' => true]);
            $metaTable->addCell(250)->addText(':');
            $metaTable->addCell(11000)->addText($val);
        }

        $section->addTextBreak(1);

        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '334155',
            'cellMargin' => 55,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $hdrStyle = ['bold' => true, 'size' => 9];
        $hdrCell = ['bgColor' => 'F1F5F9', 'valign' => 'center'];

        $table->addRow();
        $table->addCell(550, $hdrCell)->addText('No', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(2600, $hdrCell)->addText('Nama Penerima', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(2500, $hdrCell)->addText('Uraian', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(750, $hdrCell)->addText('Vol', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(900, $hdrCell)->addText('Satuan', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1400, $hdrCell)->addText('Harga Satuan', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1400, $hdrCell)->addText('Jumlah Bruto', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1250, $hdrCell)->addText('Potongan Pajak', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1500, $hdrCell)->addText('Jumlah Diterima', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1350, $hdrCell)->addText('Tanda Tangan', $hdrStyle, ['alignment' => Jc::CENTER]);

        // 1 baris cloneRow
        $table->addRow();
        $table->addCell(550)->addText('${item_no}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(2600)->addText('${item_penerima}');
        $table->addCell(2500)->addText('${item_nama}');
        $table->addCell(750)->addText('${item_volume}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(900)->addText('${item_satuan}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(1400)->addText('${item_harga_rupiah}', null, ['alignment' => Jc::END]);
        $table->addCell(1400)->addText('${item_subtotal_rupiah}', null, ['alignment' => Jc::END]);
        $table->addCell(1250)->addText('${item_pajak_rupiah}', null, ['alignment' => Jc::END]);
        $table->addCell(1500)->addText('${item_bersih_rupiah}', null, ['alignment' => Jc::END]);
        $table->addCell(1350)->addText(' ', null, ['alignment' => Jc::CENTER]);

        // Baris Total
        $table->addRow();
        $table->addCell(8700, ['gridSpan' => 6, 'bgColor' => 'F8FAFC'])->addText('JUMLAH TOTAL', ['bold' => true], ['alignment' => Jc::END]);
        $table->addCell(1400, ['bgColor' => 'F8FAFC'])->addText('${jumlah_rupiah}', ['bold' => true], ['alignment' => Jc::END]);
        $table->addCell(1250, ['bgColor' => 'F8FAFC'])->addText('${potongan_pajak}', ['bold' => true], ['alignment' => Jc::END]);
        $table->addCell(1500, ['bgColor' => 'F8FAFC'])->addText('${jumlah_diterima_rupiah}', ['bold' => true], ['alignment' => Jc::END]);
        $table->addCell(1350, ['bgColor' => 'F8FAFC'])->addText(' ');

        $section->addTextBreak(1);
        $section->addText('Terbilang: ${terbilang_diterima_title}', ['italic' => true, 'size' => 9.5]);
        $section->addTextBreak(1);

        $sigTable = $section->addTable([
            'borderSize' => 0,
            'borderColor' => 'FFFFFF',
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $center = ['alignment' => Jc::CENTER, 'spaceAfter' => 20];
        $sigTable->addRow();

        $left = $sigTable->addCell(7000);
        $left->addText('Mengetahui,', null, $center);
        $left->addText('Kepala Sekolah', ['bold' => true], $center);
        $left->addTextBreak(3);
        $left->addText('${kepala_sekolah}', ['bold' => true, 'underline' => 'single'], $center);
        $left->addText('${label_nip_kepala_sekolah}. ${nip_kepala_sekolah}', ['size' => 9], $center);

        $right = $sigTable->addCell(7000);
        $right->addText('${tanggal_lunas}', null, $center);
        $right->addText('Bendahara ${sumber_dana}', ['bold' => true], $center);
        $right->addTextBreak(3);
        $right->addText('${bendahara}', ['bold' => true, 'underline' => 'single'], $center);
        $right->addText('${label_nip_bendahara}. ${nip_bendahara}', ['size' => 9], $center);

        $tempDir = $this->ensureTempDir();
        $path = $tempDir.DIRECTORY_SEPARATOR.'contoh_template_tanda_terima_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');

        return $path;
    }

    protected function generateBastSampleDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10.5);

        $section = $phpWord->addSection([
            'marginTop' => 700,
            'marginBottom' => 700,
            'marginLeft' => 900,
            'marginRight' => 900,
        ]);

        $section->addText('${kop_surat}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);
        $section->addText('BERITA ACARA SERAH TERIMA BARANG', ['bold' => true, 'underline' => 'single', 'size' => 13], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('Nomor: ${nomor_bast}', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        $section->addText(
            'Pada hari ini, ${tanggal_bast_lengkap}, yang bertanda tangan di bawah ini:',
            null,
            ['alignment' => Jc::BOTH, 'spaceAfter' => 100]
        );

        $section->addText('1. PIHAK PERTAMA (Yang Menyerahkan)', ['bold' => true], ['spaceAfter' => 40]);
        $p1Table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['Nama', '${pihak_pertama_nama}'],
            ['Jabatan', '${pihak_pertama_jabatan}'],
            ['Perusahaan / Instansi', '${pihak_pertama_instansi}'],
            ['Alamat', '${pihak_pertama_alamat}'],
        ] as [$lbl, $val]) {
            $p1Table->addRow();
            $p1Table->addCell(2600)->addText($lbl);
            $p1Table->addCell(250)->addText(':');
            $p1Table->addCell(7200)->addText($val);
        }
        $section->addText('Selanjutnya disebut sebagai PIHAK PERTAMA.', ['italic' => true, 'size' => 9.5], ['spaceAfter' => 100]);

        $section->addText('2. PIHAK KEDUA (Yang Menerima)', ['bold' => true], ['spaceAfter' => 40]);
        $p2Table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['Nama', '${pihak_kedua_nama}'],
            ['Jabatan', '${pihak_kedua_jabatan}'],
            ['Instansi', '${pihak_kedua_instansi}'],
            ['Alamat', '${pihak_kedua_alamat}'],
        ] as [$lbl, $val]) {
            $p2Table->addRow();
            $p2Table->addCell(2600)->addText($lbl);
            $p2Table->addCell(250)->addText(':');
            $p2Table->addCell(7200)->addText($val);
        }
        $section->addText('Selanjutnya disebut sebagai PIHAK KEDUA.', ['italic' => true, 'size' => 9.5], ['spaceAfter' => 120]);

        $section->addText(
            'PIHAK PERTAMA dengan ini menyerahkan barang kepada PIHAK KEDUA, dan PIHAK KEDUA menyatakan telah menerima barang dalam kondisi baik dengan rincian sebagai berikut:',
            null,
            ['alignment' => Jc::BOTH, 'spaceAfter' => 100]
        );

        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '334155',
            'cellMargin' => 55,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $hdrStyle = ['bold' => true, 'size' => 9.5];
        $hdrCell = ['bgColor' => 'F1F5F9', 'valign' => 'center'];

        $table->addRow();
        $table->addCell(550, $hdrCell)->addText('No', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(3350, $hdrCell)->addText('Nama Barang', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(800, $hdrCell)->addText('Jumlah', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1000, $hdrCell)->addText('Satuan', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1100, $hdrCell)->addText('Kondisi', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1600, $hdrCell)->addText('Harga Satuan', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1600, $hdrCell)->addText('Total Harga', $hdrStyle, ['alignment' => Jc::CENTER]);

        $table->addRow();
        $table->addCell(550)->addText('${item_no}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(3350)->addText('${item_nama}');
        $table->addCell(800)->addText('${item_volume}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(1000)->addText('${item_satuan}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(1100)->addText('${item_kondisi}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(1600)->addText('${item_harga_rupiah}', null, ['alignment' => Jc::END]);
        $table->addCell(1600)->addText('${item_subtotal_rupiah}', null, ['alignment' => Jc::END]);

        $table->addRow();
        $table->addCell(8400, ['gridSpan' => 6, 'bgColor' => 'F8FAFC'])->addText('TOTAL KESELURUHAN', ['bold' => true], ['alignment' => Jc::END]);
        $table->addCell(1600, ['bgColor' => 'F8FAFC'])->addText('${jumlah_rupiah}', ['bold' => true], ['alignment' => Jc::END]);

        $section->addTextBreak(1);
        $section->addText(
            'Nilai total barang yang diserahterimakan sebesar ${jumlah_rupiah} (${terbilang_title}) bersumber dari dana ${sumber_dana} Tahun Anggaran ${tahun_anggaran}.',
            null,
            ['alignment' => Jc::BOTH, 'spaceAfter' => 100]
        );
        $section->addText(
            'Demikian Berita Acara Serah Terima Barang ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.',
            null,
            ['alignment' => Jc::BOTH, 'spaceAfter' => 160]
        );

        $sigTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        $center = ['alignment' => Jc::CENTER, 'spaceAfter' => 20];
        $sigTable->addRow();

        $left = $sigTable->addCell(5000);
        $left->addText('Yang Menyerahkan,', null, $center);
        $left->addText('PIHAK PERTAMA', ['bold' => true], $center);
        $left->addTextBreak(3);
        $left->addText('${pihak_pertama_nama}', ['bold' => true, 'underline' => 'single'], $center);
        $left->addText('${pihak_pertama_jabatan}', ['size' => 9], $center);

        $right = $sigTable->addCell(5000);
        $right->addText('${kabupaten_kota}, ${tanggal_bast}', null, $center);
        $right->addText('PIHAK KEDUA', ['bold' => true], $center);
        $right->addTextBreak(3);
        $right->addText('${pihak_kedua_nama}', ['bold' => true, 'underline' => 'single'], $center);
        $right->addText('${pihak_kedua_jabatan}', ['size' => 9], $center);

        $tempDir = $this->ensureTempDir();
        $path = $tempDir.DIRECTORY_SEPARATOR.'contoh_template_bast_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');

        return $path;
    }

    protected function generateSuratPesananSampleDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10.5);

        $section = $phpWord->addSection([
            'marginTop' => 700,
            'marginBottom' => 700,
            'marginLeft' => 900,
            'marginRight' => 900,
        ]);

        $section->addText('${kop_surat}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);
        $section->addText('SURAT PESANAN (SP) BARANG / JASA', ['bold' => true, 'underline' => 'single', 'size' => 13], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('Nomor: ${nomor_sp}', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        $section->addText('Yang bertanda tangan di bawah ini (PIHAK KESATU / Pemesan):', ['bold' => true], ['spaceAfter' => 40]);
        $p1Table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['Nama', '${pihak_kesatu_nama}'],
            ['NIP', '${pihak_kesatu_nip}'],
            ['Jabatan', '${pihak_kesatu_jabatan}'],
            ['Instansi', '${pihak_kesatu_instansi}'],
            ['Alamat', '${pihak_kesatu_alamat}'],
        ] as [$lbl, $val]) {
            $p1Table->addRow();
            $p1Table->addCell(2600)->addText($lbl);
            $p1Table->addCell(250)->addText(':');
            $p1Table->addCell(7200)->addText($val);
        }

        $section->addTextBreak(1);
        $section->addText('Dengan ini memesan barang/jasa kepada (PIHAK KEDUA / Penyedia):', ['bold' => true], ['spaceAfter' => 40]);
        $p2Table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['Nama Perusahaan / Toko', '${pihak_kedua_nama_perusahaan}'],
            ['Penanggung Jawab', '${pihak_kedua_penanggung_jawab}'],
            ['Alamat Perusahaan', '${pihak_kedua_alamat}'],
            ['NPWP', '${pihak_kedua_npwp}'],
        ] as [$lbl, $val]) {
            $p2Table->addRow();
            $p2Table->addCell(2600)->addText($lbl);
            $p2Table->addCell(250)->addText(':');
            $p2Table->addCell(7200)->addText($val);
        }

        $section->addTextBreak(1);
        $section->addText('Rincian Pesanan:', ['bold' => true], ['spaceAfter' => 60]);

        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '334155',
            'cellMargin' => 55,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $hdrStyle = ['bold' => true, 'size' => 9.5];
        $hdrCell = ['bgColor' => 'F1F5F9', 'valign' => 'center'];

        $table->addRow();
        $table->addCell(600, $hdrCell)->addText('No', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(4200, $hdrCell)->addText('Nama Barang / Jasa', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(900, $hdrCell)->addText('Vol', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1100, $hdrCell)->addText('Satuan', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1600, $hdrCell)->addText('Harga Satuan', $hdrStyle, ['alignment' => Jc::CENTER]);
        $table->addCell(1600, $hdrCell)->addText('Total Harga', $hdrStyle, ['alignment' => Jc::CENTER]);

        $table->addRow();
        $table->addCell(600)->addText('${item_no}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(4200)->addText('${item_nama}');
        $table->addCell(900)->addText('${item_volume}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(1100)->addText('${item_satuan}', null, ['alignment' => Jc::CENTER]);
        $table->addCell(1600)->addText('${item_harga_rupiah}', null, ['alignment' => Jc::END]);
        $table->addCell(1600)->addText('${item_subtotal_rupiah}', null, ['alignment' => Jc::END]);

        $table->addRow();
        $table->addCell(8400, ['gridSpan' => 5, 'bgColor' => 'F8FAFC'])->addText('TOTAL HARGA', ['bold' => true], ['alignment' => Jc::END]);
        $table->addCell(1600, ['bgColor' => 'F8FAFC'])->addText('${jumlah_rupiah}', ['bold' => true], ['alignment' => Jc::END]);

        $section->addTextBreak(1);
        $section->addText('Terbilang: ${terbilang_title}', ['italic' => true, 'size' => 9.5], ['spaceAfter' => 100]);

        $section->addText('Syarat dan Ketentuan:', ['bold' => true], ['spaceAfter' => 40]);
        $section->addText('1. Waktu Pengiriman: ${waktu_pengiriman}', null, ['spaceAfter' => 30]);
        $section->addText('2. Kondisi Barang: ${kondisi_barang}', null, ['spaceAfter' => 30]);
        $section->addText('3. Ketentuan Pembayaran: ${ketentuan_pembayaran}', null, ['spaceAfter' => 30]);
        $section->addText('4. Sumber Dana: ${sumber_dana_sp}', null, ['spaceAfter' => 160]);

        $sigTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        $center = ['alignment' => Jc::CENTER, 'spaceAfter' => 20];
        $sigTable->addRow();

        $left = $sigTable->addCell(5000);
        $left->addText('Menyetujui,', null, $center);
        $left->addText('PIHAK KEDUA (Penyedia)', ['bold' => true], $center);
        $left->addTextBreak(3);
        $left->addText('${pihak_kedua_penanggung_jawab}', ['bold' => true, 'underline' => 'single'], $center);
        $left->addText('${pihak_kedua_nama_perusahaan}', ['size' => 9], $center);

        $right = $sigTable->addCell(5000);
        $right->addText('${kabupaten_kota}, ${tanggal_sp}', null, $center);
        $right->addText('PIHAK KESATU (Pemesan)', ['bold' => true], $center);
        $right->addTextBreak(3);
        $right->addText('${pihak_kesatu_nama}', ['bold' => true, 'underline' => 'single'], $center);
        $right->addText('${label_nip_kepala_sekolah}. ${pihak_kesatu_nip}', ['size' => 9], $center);

        $tempDir = $this->ensureTempDir();
        $path = $tempDir.DIRECTORY_SEPARATOR.'contoh_template_surat_pesanan_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');

        return $path;
    }

    protected function generateBapSampleDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10.5);

        $section = $phpWord->addSection([
            'marginTop' => 700,
            'marginBottom' => 700,
            'marginLeft' => 900,
            'marginRight' => 900,
        ]);

        $section->addText('${kop_surat}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);
        $section->addText('BERITA ACARA PEMBAYARAN', ['bold' => true, 'underline' => 'single', 'size' => 12.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 30]);
        $section->addText('Nomor : ${nomor_bap}', ['size' => 10.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 140]);

        $introRun = $section->addTextRun(['alignment' => Jc::BOTH, 'spaceAfter' => 100]);
        $introRun->addText('Pada hari ini ');
        $introRun->addText('${hari_bap}', ['bold' => true]);
        $introRun->addText(' tanggal ');
        $introRun->addText('${tanggal_bap_terbilang}', ['bold' => true]);
        $introRun->addText(' bulan ');
        $introRun->addText('${bulan_bap}', ['bold' => true]);
        $introRun->addText(' tahun ');
        $introRun->addText('${tahun_bap_terbilang}', ['bold' => true]);
        $introRun->addText(', yang bertanda tangan di bawah ini masing-masing :');

        $p1Table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 25, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['1.', 'Nama', '${pihak_pertama_nama}'],
            ['', '${pihak_pertama_jenis_id}', '${pihak_pertama_nip}'],
            ['', 'Jabatan', '${pihak_pertama_jabatan}'],
            ['', 'Alamat', '${pihak_pertama_alamat}'],
        ] as [$num, $lbl, $val]) {
            $p1Table->addRow();
            $p1Table->addCell(450)->addText($num);
            $p1Table->addCell(1800)->addText($lbl);
            $p1Table->addCell(250)->addText(':');
            $p1Table->addCell(7500)->addText($val);
        }
        $p1Close = $section->addTextRun(['spaceBefore' => 40, 'spaceAfter' => 100]);
        $p1Close->addText('Yang selanjutnya disebut sebagai ');
        $p1Close->addText('PIHAK PERTAMA', ['bold' => true]);

        $p2Table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 25, 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['2.', 'Nama', '${pihak_kedua_nama}'],
            ['', 'Jabatan', '${pihak_kedua_jabatan} ${pihak_kedua_instansi}'],
            ['', 'Alamat', '${pihak_kedua_alamat}'],
        ] as [$num, $lbl, $val]) {
            $p2Table->addRow();
            $p2Table->addCell(450)->addText($num);
            $p2Table->addCell(1800)->addText($lbl);
            $p2Table->addCell(250)->addText(':');
            $p2Table->addCell(7500)->addText($val);
        }
        $p2Close = $section->addTextRun(['spaceBefore' => 40, 'spaceAfter' => 100]);
        $p2Close->addText('Yang selanjutnya disebut sebagai ');
        $p2Close->addText('PIHAK KEDUA', ['bold' => true]);

        $section->addText('Berdasarkan :', null, ['spaceAfter' => 40]);
        $section->addText(
            '1. Sehubungan dengan Surat Pemesanan Barang / Jasa dengan Surat Pemesanan Nomor Order ${nomor_sp}, Tanggal ${tanggal_sp}, untuk pekerjaan, ${uraian_pekerjaan}',
            null,
            ['alignment' => Jc::BOTH, 'indentation' => ['left' => 280], 'spaceAfter' => 60]
        );
        $section->addText(
            '2. Sesuai dengan Berita acara Pemeriksaan hasil Pekerjaan Nomor : ${nomor_pemeriksaan} Tanggal ${tanggal_pemeriksaan} Bahwa pekerjaan telah mencapai ${persentase_pekerjaan} maka PIHAK KEDUA berhak menerima pembayaran dari pihak Pertama ${nama_sekolah}, untuk ${nama_kegiatan}',
            null,
            ['alignment' => Jc::BOTH, 'indentation' => ['left' => 280], 'spaceAfter' => 100]
        );

        $makaRun = $section->addTextRun(['spaceAfter' => 60]);
        $makaRun->addText('Maka ');
        $makaRun->addText('PIHAK KEDUA', ['bold' => true]);
        $makaRun->addText(' berhak menerima pembayaran sebesar :');

        $nomTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 25, 'width' => 100 * 50, 'unit' => 'pct']);
        $nomTable->addRow();
        $nomTable->addCell(450)->addText('');
        $nomTable->addCell(1800)->addText('Nominal');
        $nomTable->addCell(250)->addText(':');
        $nomTable->addCell(7500)->addText('${nominal_rupiah}', ['bold' => true]);
        $nomTable->addRow();
        $nomTable->addCell(450)->addText('');
        $nomTable->addCell(1800)->addText('Terbilang');
        $nomTable->addCell(250)->addText(':');
        $nomTable->addCell(7500)->addText('( ${terbilang} )', ['bold' => true, 'italic' => true]);

        $section->addText(
            'Demikian Berita Acara Pembayaran ini dibuat untuk dipergunakan sebagaimana mestinya.',
            null,
            ['alignment' => Jc::BOTH, 'spaceBefore' => 100, 'spaceAfter' => 180]
        );

        $sigTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        $leftAlign = ['alignment' => Jc::START, 'spaceAfter' => 15];
        $sigTable->addRow();

        $left = $sigTable->addCell(5000);
        $left->addText('PIHAK PERTAMA,', null, $leftAlign);
        $left->addText('Selaku Kuasa Pengguna Anggaran', null, $leftAlign);
        $left->addText('Kepala Sekolah', null, $leftAlign);
        $left->addTextBreak(3);
        $left->addText('${pihak_pertama_nama}', ['bold' => true, 'underline' => 'single'], $leftAlign);

        $right = $sigTable->addCell(5000);
        $right->addText('PIHAK KEDUA,', null, $leftAlign);
        $right->addText('Yang Menerima', null, $leftAlign);
        $right->addText('${pihak_kedua_instansi}', null, $leftAlign);
        $right->addTextBreak(3);
        $right->addText('${pihak_kedua_nama}', ['bold' => true, 'underline' => 'single'], $leftAlign);
        $right->addText('${pihak_kedua_jabatan}', null, $leftAlign);

        // Halaman 2: Lampiran Foto Dokumentasi Pembayaran
        $section->addPageBreak();
        $section->addText('${kop_surat}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 100]);
        $section->addText('LAMPIRAN DOKUMENTASI PEMBAYARAN', ['bold' => true, 'underline' => 'single', 'size' => 12], ['alignment' => Jc::CENTER, 'spaceAfter' => 30]);
        $section->addText('Berita Acara Pembayaran Nomor : ${nomor_bap}', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 140]);

        $fotoTable = $section->addTable([
            'borderSize' => 6,
            'borderColor' => 'CBD5E1',
            'cellMargin' => 90,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        foreach ([[1, 2], [3, 4]] as [$leftSlot, $rightSlot]) {
            $fotoTable->addRow();
            foreach ([$leftSlot, $rightSlot] as $slot) {
                $cell = $fotoTable->addCell(5000, ['valign' => 'top']);
                $cell->addText('${foto_dokumentasi_'.$slot.'}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
                $cell->addText('${foto_dokumentasi_'.$slot.'_keterangan}', ['bold' => true, 'size' => 9], ['alignment' => Jc::CENTER]);
            }
        }

        $tempDir = $this->ensureTempDir();
        $path = $tempDir.DIRECTORY_SEPARATOR.'contoh_template_bap_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');

        return $path;
    }

    protected function generateSpkSampleDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'marginTop' => 650,
            'marginBottom' => 650,
            'marginLeft' => 800,
            'marginRight' => 800,
        ]);

        $section->addText('${kop_surat}', ['size' => 9, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceAfter' => 100]);

        $boxStyle = ['borderSize' => 6, 'borderColor' => '000000', 'cellMargin' => 65, 'width' => 100 * 50, 'unit' => 'pct'];
        $headerTable = $section->addTable($boxStyle);

        $headerTable->addRow();
        $headerTable->addCell(4500, ['vMerge' => 'restart', 'valign' => 'center'])
            ->addText('SURAT PERINTAH KERJA ( SPK )', ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER]);
        $headerTable->addCell(5500)->addText('Nama Satuan Pendidikan : ${nama_satuan_pendidikan}', ['bold' => true]);

        $headerTable->addRow();
        $headerTable->addCell(4500, ['vMerge' => 'continue']);
        $metaCell = $headerTable->addCell(5500);
        $metaCell->addText('Nomor SPK : ${nomor_spk}');
        $metaCell->addText('Tanggal   : ${tanggal_spk}');

        $headerTable->addRow();
        $paketCell = $headerTable->addCell(4500);
        $paketCell->addText('NAMA PAKET :', ['bold' => true], ['spaceAfter' => 80]);
        $paketCell->addText('${nama_paket}', ['bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 80]);
        $paketCell->addText('${uraian_paket}', ['bold' => true], ['alignment' => Jc::CENTER]);
        $headerTable->addCell(5500, ['valign' => 'center'])
            ->addText('${keterangan_berlaku}', ['bold' => true], ['alignment' => Jc::CENTER]);

        $headerTable->addRow();
        $sumberCell = $headerTable->addCell(10000, ['gridSpan' => 2]);
        $sumberRun = $sumberCell->addTextRun();
        $sumberRun->addText('SUMBER DANA : ', ['bold' => true]);
        $sumberRun->addText('${sumber_dana}');

        $headerTable->addRow();
        $waktuCell = $headerTable->addCell(10000, ['gridSpan' => 2]);
        $waktuCell->addText('Waktu Pelaksana Kegiatan    : ${waktu_pelaksana}');
        $waktuCell->addText('Waktu Penyelesaian Kegiatan : ${waktu_penyelesaian}');

        $section->addTextBreak(1);

        $itemTable = $section->addTable($boxStyle);
        $itemTable->addRow();
        $itemTable->addCell(10000, ['gridSpan' => 7])
            ->addText('RINCIAN PEKERJAAN', ['bold' => true], ['alignment' => Jc::CENTER]);

        $itemTable->addRow();
        foreach ([
            ['No', 600],
            ['Uraian Barang / Jasa', 2500],
            ['Spesifikasi', 1900],
            ['QTY', 800],
            ['Satuan', 1000],
            ['Harga Satuan', 1500],
            ['Sub Total', 1700],
        ] as [$heading, $w]) {
            $itemTable->addCell($w, ['bgColor' => 'F8FAFC'])->addText($heading, ['bold' => true], ['alignment' => Jc::CENTER]);
        }

        $itemTable->addRow();
        $itemTable->addCell(600)->addText('${item_no}', null, ['alignment' => Jc::CENTER]);
        $itemTable->addCell(2500)->addText('${item_nama}');
        $itemTable->addCell(1900)->addText('${item_spesifikasi}');
        $itemTable->addCell(800)->addText('${item_qty}', null, ['alignment' => Jc::END]);
        $itemTable->addCell(1000)->addText('${item_satuan}', null, ['alignment' => Jc::CENTER]);
        $itemTable->addCell(1500)->addText('${item_harga_rupiah}', null, ['alignment' => Jc::END]);
        $itemTable->addCell(1700)->addText('${item_subtotal_rupiah}', null, ['alignment' => Jc::END]);

        $itemTable->addRow();
        $itemTable->addCell(6800, ['gridSpan' => 5, 'vMerge' => 'restart']);
        $itemTable->addCell(1500)->addText('SUB TOTAL', ['bold' => true], ['alignment' => Jc::CENTER]);
        $itemTable->addCell(1700)->addText('${sub_total_rupiah}', ['bold' => true], ['alignment' => Jc::END]);

        foreach ([
            ['DPP Nilai Lain', '${dpp_nilai_lain_rupiah}', false],
            ['PPN12%', '${ppn_12_rupiah}', true],
            ['DPP PPH', '${dpp_pph_rupiah}', false],
            ['Total Harga', '${total_harga_rupiah}', true],
        ] as [$lbl, $tag, $bold]) {
            $itemTable->addRow();
            $itemTable->addCell(6800, ['gridSpan' => 5, 'vMerge' => 'continue']);
            $itemTable->addCell(1500)->addText($lbl, $bold ? ['bold' => true] : null, ['alignment' => Jc::CENTER]);
            $itemTable->addCell(1700)->addText($tag, $bold ? ['bold' => true] : null, ['alignment' => Jc::END]);
        }

        $itemTable->addRow();
        $itemTable->addCell(10000, ['gridSpan' => 7])
            ->addText('Terbilang : ( ${terbilang} )', ['bold' => true, 'italic' => true]);

        $section->addText('INSTRUKSI KEPADA PENYEDIA :', null, ['spaceBefore' => 140, 'spaceAfter' => 30]);
        $section->addText('${instruksi_penyedia}', null, ['alignment' => Jc::BOTH, 'spaceAfter' => 160]);

        $sigTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        $leftAlign = ['alignment' => Jc::START, 'spaceAfter' => 15];
        $sigTable->addRow();

        $left = $sigTable->addCell(3800);
        $left->addText('Untuk dan atas nama', null, $leftAlign);
        $left->addText('${pihak_pertama_instansi}', null, $leftAlign);
        $left->addText('Selaku Kuasa Pengguna Anggaran', null, $leftAlign);
        $left->addTextBreak(3);
        $left->addText('${pihak_pertama_nama}', ['bold' => true, 'underline' => 'single'], $leftAlign);
        $left->addText('${pihak_pertama_jabatan}', null, $leftAlign);

        $sigTable->addCell(2800);

        $right = $sigTable->addCell(3400);
        $right->addText('Untuk dan atas nama', null, $leftAlign);
        $right->addText('${pihak_kedua_instansi}', null, $leftAlign);
        $right->addText('Selaku Penyedia,', null, $leftAlign);
        $right->addTextBreak(3);
        $right->addText('${pihak_kedua_nama}', ['bold' => true, 'underline' => 'single'], $leftAlign);
        $right->addText('${pihak_kedua_jabatan}', null, $leftAlign);

        $tempDir = $this->ensureTempDir();
        $path = $tempDir.DIRECTORY_SEPARATOR.'contoh_template_spk_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');

        return $path;
    }

    protected function generateRekeningKoranSampleDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(9);

        $section = $phpWord->addSection([
            'marginTop' => 550,
            'marginBottom' => 550,
            'marginLeft' => 650,
            'marginRight' => 650,
        ]);

        $hdrTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        $hdrTable->addRow();
        $bankCell = $hdrTable->addCell(5600);
        $bankCell->addText('${logo_bank}', ['size' => 8, 'color' => '64748B']);
        $bankCell->addText('${nama_bank}', ['bold' => true, 'size' => 10]);
        $bankCell->addText('${kantor_cabang}', ['bold' => true, 'size' => 9.5]);
        $bankCell->addText('${alamat_bank}', ['bold' => true, 'size' => 9]);

        $nasabahCell = $hdrTable->addCell(4400);
        $nasabahCell->addText('${nama_nasabah}', ['bold' => true, 'size' => 9.5]);
        $nasabahCell->addText('${alamat_nasabah}', ['bold' => true, 'size' => 9]);

        $infoTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['NO. REKENING', '${nomor_rekening}'],
            ['MATA UANG', '${mata_uang}'],
            ['NPWP', '${npwp}'],
            ['PERIODE', '${periode}'],
        ] as [$lbl, $val]) {
            $infoTable->addRow();
            $infoTable->addCell(1800)->addText($lbl);
            $infoTable->addCell(200)->addText(':');
            $infoTable->addCell(8000)->addText($val);
        }

        $section->addText('REKENING KORAN', ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER, 'spaceBefore' => 100, 'spaceAfter' => 80]);

        $ledger = $section->addTable(['borderSize' => 6, 'borderColor' => '334155', 'cellMargin' => 35, 'width' => 100 * 50, 'unit' => 'pct']);
        $ledger->addRow();
        foreach ([
            ['No', 450],
            ['Tgl Transaksi', 950],
            ['No. Arsip', 1100],
            ['Kode', 500],
            ['Keterangan', 2200],
            ['Mutasi Debet', 1150],
            ['Mutasi Kredit', 1150],
            ['Saldo', 1200],
            ['D/K', 350],
            ['UserId', 500],
            ['Cab Lok', 450],
        ] as [$h, $w]) {
            $ledger->addCell($w, ['bgColor' => 'F8FAFC'])->addText($h, ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
        }

        $ledger->addRow();
        $ledger->addCell(7500, ['gridSpan' => 7])->addText('SALDO AWAL', ['bold' => true, 'size' => 8]);
        $ledger->addCell(1200)->addText('${saldo_awal}', ['bold' => true, 'size' => 8], ['alignment' => Jc::END]);
        $ledger->addCell(1300, ['gridSpan' => 3]);

        $ledger->addRow();
        $ledger->addCell(450)->addText('${item_no}', ['size' => 8], ['alignment' => Jc::CENTER]);
        $ledger->addCell(950)->addText('${item_tanggal}', ['size' => 8]);
        $ledger->addCell(1100)->addText('${item_no_arsip}', ['size' => 8]);
        $ledger->addCell(500)->addText('${item_kode}', ['size' => 8], ['alignment' => Jc::CENTER]);
        $ledger->addCell(2200)->addText('${item_keterangan}', ['size' => 8]);
        $ledger->addCell(1150)->addText('${item_debet}', ['size' => 8], ['alignment' => Jc::END]);
        $ledger->addCell(1150)->addText('${item_kredit}', ['size' => 8], ['alignment' => Jc::END]);
        $ledger->addCell(1200)->addText('${item_saldo}', ['size' => 8], ['alignment' => Jc::END]);
        $ledger->addCell(350)->addText('${item_dk}', ['size' => 8], ['alignment' => Jc::CENTER]);
        $ledger->addCell(500)->addText('${item_user_id}', ['size' => 8]);
        $ledger->addCell(450)->addText('${item_cab_lok}', ['size' => 8], ['alignment' => Jc::CENTER]);

        $section->addTextBreak(1);

        $sumTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['SALDO AWAL', '${saldo_awal}', ''],
            ['MUTASI DB', '${total_mutasi_debet}', ''],
            ['MUTASI KR', '${total_mutasi_kredit}', ''],
            ['SALDO AKHIR', '${saldo_akhir}', '${saldo_akhir_dk}'],
        ] as [$lbl, $val, $dk]) {
            $sumTable->addRow();
            $sumTable->addCell(5400);
            $sumTable->addCell(1800)->addText($lbl, $lbl === 'SALDO AKHIR' ? ['bold' => true] : null);
            $sumTable->addCell(2200)->addText($val, $lbl === 'SALDO AKHIR' ? ['bold' => true] : null, ['alignment' => Jc::END]);
            $sumTable->addCell(600)->addText($dk, ['bold' => true], ['alignment' => Jc::CENTER]);
        }

        $section->addText('${kota_cetak}', null, ['alignment' => Jc::END, 'spaceBefore' => 160, 'spaceAfter' => 20]);
        $section->addText('Tgl : ${tanggal_cetak}', null, ['alignment' => Jc::END, 'spaceAfter' => 240]);
        $section->addText('( ${nama_penandatangan} )', ['bold' => true], ['alignment' => Jc::END]);

        $tempDir = $this->ensureTempDir();
        $path = $tempDir.DIRECTORY_SEPARATOR.'contoh_template_rekening_koran_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');

        return $path;
    }
}
