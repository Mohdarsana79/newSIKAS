<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaSetorTunai extends Model
{
    use HasFactory;

    protected $table = 'bosda_setor_tunais';

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal_setor' => 'date',
        'jumlah_setor' => 'decimal:2',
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
