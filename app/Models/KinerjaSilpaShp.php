<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasShpBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KinerjaSilpaShp extends Model
{
    use HasFactory, HasShpBehavior;

    protected $guarded = ['id'];

    protected function shpVariantKey(): string
    {
        return VariantConfig::KINERJA_SILPA;
    }
}
