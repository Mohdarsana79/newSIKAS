<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SekolahProfile extends Model
{
    use HasFactory;

    public const VALID_KOP_BORDERS = ['double', 'single', 'none'];

    protected $table = 'sekolahs';

    protected $fillable = [
        'nama_sekolah',
        'npsn',
        'status_sekolah',
        'jenjang_sekolah',
        'kelurahan_desa',
        'kecamatan',
        'kabupaten_kota',
        'provinsi',
        'alamat',
        'kop_surat',
        'kop_surat_upload',
        'kop_surat_builder',
        'logo_daerah',
        'logo_sekolah',
        'foto_sekolah',
        'kop_mode',
        'kop_border',
        'kop_border_upload',
        'kop_dokumen',
        'kop_teks_html',
        'kop_jenis',
        'website_sync_url',
        'website_sync_token',
        'pengurus_barang_ptk_id',
        'pengurus_barang_nama',
        'pengurus_barang_nip',
        'pengurus_barang_jenis_id',
        'pengurus_barang_jabatan',
        'pengurus_barang_sk',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'kop_dokumen' => 'array',
    ];

    /**
     * Resolve active Kop mode ('upload' or 'builder').
     */
    public function resolveActiveKopJenis(): string
    {
        $jenis = strtolower(trim((string) ($this->kop_jenis ?? '')));
        if ($jenis === 'upload') {
            return 'upload';
        }
        if ($jenis === 'builder') {
            return 'builder';
        }

        return (! empty($this->kop_surat_upload) && empty($this->kop_teks_html)) ? 'upload' : 'builder';
    }

    /**
     * Resolve active Kop image path (public disk relative path).
     */
    public function resolveActiveKopPath(): ?string
    {
        if ($this->resolveActiveKopJenis() === 'upload') {
            return $this->kop_surat_upload ?: $this->kop_surat;
        }

        return $this->kop_surat_builder ?: $this->kop_surat;
    }

    /**
     * Resolve active Kop border style ('double', 'single', or 'none') for the active Kop mode.
     */
    public function resolveActiveKopBorder(): string
    {
        return self::normalizeBorderForMode(
            $this->resolveActiveKopJenis(),
            $this->kop_border_upload,
            $this->kop_border,
        );
    }

    /**
     * Canonical active-border resolver shared by SekolahProfile and PDF partials.
     */
    public static function normalizeBorderForMode(string $jenis, mixed $borderUpload, mixed $borderBuilder): string
    {
        $isUpload = strtolower(trim($jenis)) === 'upload';
        $raw = $isUpload ? $borderUpload : $borderBuilder;
        $normalized = strtolower(trim((string) ($raw ?? '')));

        if (in_array($normalized, self::VALID_KOP_BORDERS, true)) {
            return $normalized;
        }

        return $isUpload ? 'none' : 'double';
    }

    /**
     * Check if a specific document is configured to use Kop Surat.
     */
    public function hasKopForDoc(string $docKey): bool
    {
        if (empty($this->kop_surat) && empty($this->kop_surat_upload) && empty($this->kop_surat_builder) && empty($this->kop_teks_html)) {
            return false;
        }

        $docs = $this->kop_dokumen;

        return is_array($docs) && ! empty($docs[$docKey]);
    }

    public function pengurusBarangPtk(): BelongsTo
    {
        return $this->belongsTo(RefPtk::class, 'pengurus_barang_ptk_id');
    }
}
