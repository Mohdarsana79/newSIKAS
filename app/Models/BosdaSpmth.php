<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BosdaSpmth extends Model
{
    protected $table = 'bosda_spmths';

    protected $guarded = [];

    protected $casts = [
        'custom_variables' => 'array',
    ];

    public function sekolah()
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }

    public function bosdaPenganggaran()
    {
        return $this->belongsTo(BosdaPenganggaran::class, 'bosda_penganggaran_id');
    }

    public function bosdaBukuKasUmum()
    {
        return $this->belongsTo(BosdaBukuKasUmum::class, 'bosda_buku_kas_umum_id');
    }

    public function bosdaPenerimaanDana()
    {
        return $this->belongsTo(BosdaPenerimaanDana::class, 'bosda_penerimaan_dana_id');
    }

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
