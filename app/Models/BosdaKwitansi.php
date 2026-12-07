<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaKwitansi extends Model
{
    use HasFactory;

    protected $table = 'bosda_kwitansis';

    protected $guarded = ['id'];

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

    public function bosdaUraianDetail()
    {
        return $this->belongsTo(BosdaBukuKasUmumUraianDetail::class, 'bosda_bku_uraian_detail_id');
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

    public function bkuUraianDetail()
    {
        return $this->bosdaUraianDetail();
    }

    public function uraianDetail()
    {
        return $this->bosdaUraianDetail();
    }
}
