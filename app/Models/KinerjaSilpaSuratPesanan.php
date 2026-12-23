<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasSuratPesananBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KinerjaSilpaSuratPesanan extends Model
{
    use HasFactory, HasSuratPesananBehavior;

    protected $guarded = ['id'];

    protected function suratPesananVariantKey(): string
    {
        return VariantConfig::KINERJA_SILPA;
    }
}
