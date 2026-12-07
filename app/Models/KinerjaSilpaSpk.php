<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KinerjaSilpaSpk extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'rincian_items' => 'array',
        'custom_variables' => 'array',
        'tampilkan_pajak' => 'boolean',
        'auto_hitung_pajak' => 'boolean',
        'sub_total' => 'float',
        'dpp_nilai_lain' => 'float',
        'ppn_12' => 'float',
        'dpp_pph' => 'float',
        'total_harga' => 'float',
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
