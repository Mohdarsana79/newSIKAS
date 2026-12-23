<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasBastBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KinerjaBast extends Model
{
    use HasBastBehavior, HasFactory;

    protected $guarded = ['id'];

    protected function bastVariantKey(): string
    {
        return VariantConfig::KINERJA;
    }
}
