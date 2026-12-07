<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BosdaSp2b extends Model
{
    protected $table = 'bosda_sp2bs';

    protected $fillable = [
        'nomor_sp2b', 'tanggal_sp2b', 'jenis_periode', 'bulan', 'tahap', 'bosda_penganggaran_id',
        'saldo_awal', 'pendapatan', 'belanja', 'belanja_pegawai',
        'belanja_barang_jasa', 'belanja_modal',
        'belanja_modal_peralatan_mesin', 'belanja_modal_aset_tetap_lainnya',
        'belanja_modal_tanah_bangunan', 'saldo_akhir', 'custom_variables',
    ];

    protected $casts = [
        'custom_variables' => 'array',
    ];

    public function bosdaPenganggaran()
    {
        return $this->belongsTo(BosdaPenganggaran::class, 'bosda_penganggaran_id');
    }

    public function penganggaran()
    {
        return $this->bosdaPenganggaran();
    }
}
