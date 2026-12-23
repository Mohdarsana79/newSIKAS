<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasShpBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaShp extends Model
{
    use HasFactory, HasShpBehavior;

    protected $table = 'bosda_shps';

    protected $guarded = ['id'];

    protected function shpVariantKey(): string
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
