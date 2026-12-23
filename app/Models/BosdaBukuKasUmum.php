<?php

namespace App\Models;

use App\Models\Traits\HasBukuKasUmumBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaBukuKasUmum extends Model
{
    use HasBukuKasUmumBehavior, HasFactory;

    protected $table = 'bosda_buku_kas_umums';

    protected $guarded = ['id'];

    protected function penganggaranModelClass(): string
    {
        return BosdaPenganggaran::class;
    }

    protected function penganggaranForeignKey(): string
    {
        return 'bosda_penganggaran_id';
    }

    protected function uraianDetailModelClass(): string
    {
        return BosdaBukuKasUmumUraianDetail::class;
    }

    protected function bkuForeignKey(): string
    {
        return 'bosda_buku_kas_umum_id';
    }

    protected function kwitansiModelClass(): string
    {
        return BosdaKwitansi::class;
    }

    protected function tandaTerimaModelClass(): string
    {
        return BosdaTandaTerima::class;
    }

    protected function dokumenModelClass(): string
    {
        return BosdaDokumen::class;
    }

    protected function bastModelClass(): string
    {
        return BosdaBast::class;
    }

    protected function suratPesananModelClass(): string
    {
        return BosdaSuratPesanan::class;
    }

    protected function bapModelClass(): string
    {
        return BosdaBap::class;
    }

    protected function shpModelClass(): string
    {
        return BosdaShp::class;
    }

    protected function spkModelClass(): string
    {
        return BosdaSpk::class;
    }

    public function bosdaPenganggaran()
    {
        return $this->penganggaran();
    }
}
