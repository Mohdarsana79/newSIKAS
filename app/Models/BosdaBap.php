<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasBapBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaBap extends Model
{
    use HasBapBehavior, HasFactory;

    protected $table = 'bosda_baps';

    protected $guarded = ['id'];

    protected function bapVariantKey(): string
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
