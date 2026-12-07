<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BosdaDokumen extends Model
{
    protected $table = 'bosda_dokumens';

    protected $guarded = ['id'];

    public function bosdaPenganggaran()
    {
        return $this->belongsTo(BosdaPenganggaran::class, 'bosda_penganggaran_id');
    }

    public function bosdaBukuKasUmum()
    {
        return $this->belongsTo(BosdaBukuKasUmum::class, 'bosda_buku_kas_umum_id');
    }

    public function penganggaran()
    {
        return $this->bosdaPenganggaran();
    }

    public function bukuKasUmum()
    {
        return $this->bosdaBukuKasUmum();
    }
}
