<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaBap extends Model
{
    use HasFactory;

    protected $table = 'bosda_baps';

    protected $guarded = ['id'];

    protected $casts = [
        'foto_dokumentasi' => 'array',
        'tampilkan_foto_pdf' => 'boolean',
        'custom_variables' => 'array',
        'nominal' => 'float',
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

    public function penganggaran()
    {
        return $this->bosdaPenganggaran();
    }

    public function bukuKasUmum()
    {
        return $this->bosdaBukuKasUmum();
    }
}
