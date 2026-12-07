<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaRekamanPerubahan extends Model
{
    use HasFactory;

    protected $table = 'bosda_rekaman_perubahans';

    protected $fillable = [
        'bosda_penganggaran_id',
        'action',
        'description',
        'old_data',
        'new_data',
    ];

    protected $casts = [
        'old_data' => 'array',
        'new_data' => 'array',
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
