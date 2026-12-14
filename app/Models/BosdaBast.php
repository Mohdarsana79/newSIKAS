<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaBast extends Model
{
    use HasFactory;

    protected $table = 'bosda_basts';

    protected $guarded = ['id'];

    protected $casts = [
        'custom_variables' => 'array',
        'kosongkan_tanggal_pdf' => 'boolean',
        'kosongkan_ttd_pdf' => 'boolean',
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
