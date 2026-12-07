<?php

namespace App\Models;

use App\Models\Traits\HasRkasBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaRkas extends Model
{
    use HasFactory, HasRkasBehavior;

    protected $table = 'bosda_rkas';

    protected function penganggaranModelClass(): string
    {
        return BosdaPenganggaran::class;
    }

    public function penganggaranForeignKey(): string
    {
        return 'bosda_penganggaran_id';
    }

    protected function bkuUraianDetailModelClass(): string
    {
        return BosdaBukuKasUmumUraianDetail::class;
    }

    public function rkasForeignKey(): string
    {
        return 'bosda_rkas_id';
    }
}
