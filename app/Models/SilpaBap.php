<?php

namespace App\Models;

use App\Config\VariantConfig;
use App\Models\Traits\HasBapBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SilpaBap extends Model
{
    use HasBapBehavior, HasFactory;

    protected $guarded = ['id'];

    protected function bapVariantKey(): string
    {
        return VariantConfig::SILPA;
    }
}
