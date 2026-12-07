<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaBukuKasUmumUraianDetail extends Model
{
    use HasFactory;

    protected $table = 'bosda_buku_kas_umum_uraian_details';

    protected $guarded = ['id'];

    public function bosdaBukuKasUmum()
    {
        return $this->belongsTo(BosdaBukuKasUmum::class, 'bosda_buku_kas_umum_id');
    }

    public function bukuKasUmum()
    {
        return $this->bosdaBukuKasUmum();
    }

    public function kodeKegiatan()
    {
        return $this->belongsTo(KodeKegiatan::class, 'kode_kegiatan_id');
    }

    public function rekeningBelanja()
    {
        return $this->belongsTo(RekeningBelanja::class, 'rekening_belanja_id');
    }

    public function bosdaRkas()
    {
        return $this->belongsTo(BosdaRkas::class, 'bosda_rkas_id');
    }

    public function rkas()
    {
        return $this->bosdaRkas();
    }

    public function bosdaRkasPerubahan()
    {
        return $this->belongsTo(BosdaRkasPerubahan::class, 'bosda_rkas_perubahan_id');
    }

    public function rkasPerubahan()
    {
        return $this->bosdaRkasPerubahan();
    }

    public function kwitansi()
    {
        return $this->hasOne(BosdaKwitansi::class, 'bosda_bku_uraian_detail_id');
    }
}
