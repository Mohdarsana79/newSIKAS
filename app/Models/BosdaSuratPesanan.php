<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasSuratPesananBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaSuratPesanan extends Model
{
    use HasFactory, HasSuratPesananBehavior;

    protected $table = 'bosda_surat_pesanans';

    protected $guarded = ['id'];

    protected function suratPesananVariantKey(): string
    {
        return VariantConfig::BOSDA;
    }

    public function bosdaPenganggaran()
    {
        return $this->penganggaran();
    }

    public function bosdaBukuKasUmum()
    {
        return $this->bukuKasUmum();
    }
}
