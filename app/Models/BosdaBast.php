<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasBastBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaBast extends Model
{
    use HasBastBehavior, HasFactory;

    protected $table = 'bosda_basts';

    protected $guarded = ['id'];

    protected function bastVariantKey(): string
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
