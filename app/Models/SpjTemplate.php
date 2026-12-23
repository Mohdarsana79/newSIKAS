<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpjTemplate extends Model
{
    use HasFactory;

    public const TYPE_TANDA_TERIMA = 'tanda_terima';

    public const TYPE_BAST = 'bast';

    public const TYPE_SURAT_PESANAN = 'surat_pesanan';

    public const TYPE_SHP = 'shp';

    public const TYPE_BAP = 'bap';

    public const TYPE_SPK = 'spk';

    public const TYPE_REKENING_KORAN = 'rekening_koran';

    public const TYPE_SPPD = 'sppd';

    public const TYPE_KWITANSI_PERJIS = 'kwitansi_perjis';

    public const TYPE_SPMTH = 'spmth';

    public const TYPE_SPTJ = 'sptj';

    public const TYPE_SP2B = 'sp2b';

    public const TYPE_LPH = 'lph';

    public const TYPE_BKP_BANK = 'bkp_bank';

    public const TYPE_BKP_PEMBANTU = 'bkp_pembantu';

    public const TYPE_BKP_UMUM = 'bkp_umum';

    public const TYPE_BKP_PAJAK = 'bkp_pajak';

    public const TYPE_ROB = 'rob';

    public const TYPE_REG = 'reg';

    public const TYPE_BA = 'ba';

    public const TYPE_LPKB = 'lpkb';

    public const TYPE_REALISASI = 'realisasi';

    public const TYPE_REK_REALISASI = 'rek_realisasi';

    public const TYPE_BHP = 'bhp';

    public const TYPE_BHM = 'bhm';

    /** @var array<int, string> */
    public const LAPORAN_TYPES = [
        self::TYPE_SPMTH,
        self::TYPE_SPTJ,
        self::TYPE_SP2B,
        self::TYPE_LPH,
    ];

    /** @var array<int, string> */
    public const REKAPITULASI_TYPES = [
        self::TYPE_BKP_BANK,
        self::TYPE_BKP_PEMBANTU,
        self::TYPE_BKP_UMUM,
        self::TYPE_BKP_PAJAK,
        self::TYPE_ROB,
        self::TYPE_REG,
        self::TYPE_BA,
        self::TYPE_LPKB,
        self::TYPE_REALISASI,
        self::TYPE_REK_REALISASI,
        self::TYPE_BHP,
        self::TYPE_BHM,
    ];

    /** @var array<int, string> */
    public const DEFAULT_CUSTOM_VALUE_TYPES = self::REKAPITULASI_TYPES;

    /** @var array<int, string> */
    public const SPPD_PERJIS_TYPES = [
        self::TYPE_SPPD,
        self::TYPE_KWITANSI_PERJIS,
    ];

    /** @var array<int, string> */
    public const CUSTOM_FORM_TYPES = [
        self::TYPE_BAST,
        self::TYPE_SURAT_PESANAN,
        self::TYPE_SHP,
        self::TYPE_BAP,
        self::TYPE_SPK,
        self::TYPE_REKENING_KORAN,
        self::TYPE_SPPD,
        self::TYPE_KWITANSI_PERJIS,
        self::TYPE_SPMTH,
        self::TYPE_SPTJ,
        self::TYPE_SP2B,
        self::TYPE_LPH,
    ];

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_TANDA_TERIMA,
        self::TYPE_BAST,
        self::TYPE_SURAT_PESANAN,
        self::TYPE_SHP,
        self::TYPE_BAP,
        self::TYPE_SPK,
        self::TYPE_REKENING_KORAN,
        self::TYPE_SPPD,
        self::TYPE_KWITANSI_PERJIS,
        self::TYPE_SPMTH,
        self::TYPE_SPTJ,
        self::TYPE_SP2B,
        self::TYPE_LPH,
        self::TYPE_BKP_BANK,
        self::TYPE_BKP_PEMBANTU,
        self::TYPE_BKP_UMUM,
        self::TYPE_BKP_PAJAK,
        self::TYPE_ROB,
        self::TYPE_REG,
        self::TYPE_BA,
        self::TYPE_LPKB,
        self::TYPE_REALISASI,
        self::TYPE_REK_REALISASI,
        self::TYPE_BHP,
        self::TYPE_BHM,
    ];

    protected $table = 'spj_templates';

    protected $fillable = [
        'document_type',
        'nama',
        'deskripsi',
        'file_path',
        'original_filename',
        'file_size',
        'detected_variables',
        'has_item_table',
        'default_custom_values',
        'created_by',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'detected_variables' => 'array',
        'has_item_table' => 'boolean',
        'default_custom_values' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForType(Builder $query, string $type): Builder
    {
        return $query->where('document_type', $type);
    }

    public static function labelForType(string $type): string
    {
        return match ($type) {
            self::TYPE_TANDA_TERIMA => 'Tanda Terima',
            self::TYPE_BAST => 'BAST',
            self::TYPE_SURAT_PESANAN => 'Surat Pesanan',
            self::TYPE_SHP => 'SHP (Surat Hasil Pemeriksaan)',
            self::TYPE_BAP => 'BAP (Berita Acara Pembayaran)',
            self::TYPE_SPK => 'SPK (Surat Perintah Kerja)',
            self::TYPE_REKENING_KORAN => 'Rekening Koran',
            self::TYPE_SPPD => 'SPPD (Surat Perintah Perjalanan Dinas)',
            self::TYPE_KWITANSI_PERJIS => 'Kwitansi Perjis (Perjalanan Dinas)',
            self::TYPE_SPMTH => 'SPMTH',
            self::TYPE_SPTJ => 'SPTJ',
            self::TYPE_SP2B => 'SP2B',
            self::TYPE_LPH => 'LPH',
            self::TYPE_BKP_BANK => 'BKP Bank',
            self::TYPE_BKP_PEMBANTU => 'BKP Pembantu Tunai',
            self::TYPE_BKP_UMUM => 'BKP Umum',
            self::TYPE_BKP_PAJAK => 'BKP Pajak',
            self::TYPE_ROB => 'ROB (Rincian Objek Belanja)',
            self::TYPE_REG => 'Registrasi Penutupan Kas',
            self::TYPE_BA => 'Berita Acara Penutupan Kas',
            self::TYPE_LPKB => 'Laporan Penutupan Kas Bulanan',
            self::TYPE_REALISASI => 'Realisasi Penggunaan Dana',
            self::TYPE_REK_REALISASI => 'Rekapitulasi Realisasi per Rekening',
            self::TYPE_BHP => 'BHP (Buku Habis Pakai)',
            self::TYPE_BHM => 'BHM (Buku Harta Modal)',
            default => strtoupper($type),
        };
    }

    public static function storageDirectoryForType(string $type): string
    {
        return 'spj_templates/'.$type;
    }
}
