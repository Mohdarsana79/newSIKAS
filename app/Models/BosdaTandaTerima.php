<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaTandaTerima extends Model
{
    use HasFactory;

    protected $table = 'bosda_tanda_terimas';

    protected $fillable = [
        'sekolah_id',
        'bosda_penganggaran_id',
        'kode_kegiatan_id',
        'kode_rekening_id',
        'bosda_penerimaan_dana_id',
        'bosda_buku_kas_umum_id',
    ];

    public function sekolah()
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }

    public function bosdaPenganggaran()
    {
        return $this->belongsTo(BosdaPenganggaran::class, 'bosda_penganggaran_id');
    }

    public function kodeKegiatan()
    {
        return $this->belongsTo(KodeKegiatan::class, 'kode_kegiatan_id');
    }

    public function rekeningBelanja()
    {
        return $this->belongsTo(RekeningBelanja::class, 'kode_rekening_id');
    }

    public function bosdaPenerimaanDana()
    {
        return $this->belongsTo(BosdaPenerimaanDana::class, 'bosda_penerimaan_dana_id');
    }

    public function bosdaBukuKasUmum()
    {
        return $this->belongsTo(BosdaBukuKasUmum::class, 'bosda_buku_kas_umum_id');
    }

    // Standardized Aliases for Variant Support
    public function penganggaran()
    {
        return $this->bosdaPenganggaran();
    }

    public function penerimaanDana()
    {
        return $this->bosdaPenerimaanDana();
    }

    public function bukuKasUmum()
    {
        return $this->bosdaBukuKasUmum();
    }
}
