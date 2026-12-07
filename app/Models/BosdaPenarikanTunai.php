<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaPenarikanTunai extends Model
{
    use HasFactory;

    protected $table = 'bosda_penarikan_tunais';

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal_penarikan' => 'date',
        'jumlah_penarikan' => 'decimal:2',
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
