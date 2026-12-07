<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RekeningKoran extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'tahun_anggaran' => 'integer',
        'mutasi_items' => 'array',
        'custom_variables' => 'array',
        'saldo_awal' => 'float',
        'total_mutasi_debet' => 'float',
        'total_mutasi_kredit' => 'float',
        'saldo_akhir' => 'float',
    ];

    public function sekolah()
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }
}
