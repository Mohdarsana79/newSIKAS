<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KinerjaSilpaBap extends Model
{
    use HasFactory;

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

    public function penganggaran()
    {
        return $this->belongsTo(KinerjaSilpaPenganggaran::class, 'kinerja_silpa_penganggaran_id');
    }

    public function bukuKasUmum()
    {
        return $this->belongsTo(KinerjaSilpaBukuKasUmum::class, 'kinerja_silpa_buku_kas_umum_id');
    }
}
