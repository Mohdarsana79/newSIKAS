<?php

namespace App\Models;

use App\Models\Traits\HasPenganggaranBehavior;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BosdaPenganggaran extends Model
{
    use HasFactory, HasPenganggaranBehavior;

    protected $table = 'bosda_penganggarans';

    protected function rkasModelClass(): string
    {
        return BosdaRkas::class;
    }

    protected function rkasForeignKey(): string
    {
        return 'bosda_penganggaran_id';
    }

    protected function penerimaanDanaModelClass(): string
    {
        return BosdaPenerimaanDana::class;
    }

    protected function penerimaanDanaForeignKey(): string
    {
        return 'bosda_penganggaran_id';
    }

    protected function bukuKasUmumModelClass(): string
    {
        return BosdaBukuKasUmum::class;
    }

    protected function bukuKasUmumForeignKey(): string
    {
        return 'bosda_penganggaran_id';
    }

    public function rkasPerubahans()
    {
        return $this->hasMany(BosdaRkasPerubahan::class, 'bosda_penganggaran_id');
    }

    public function rekamanPerubahans()
    {
        return $this->hasMany(BosdaRekamanPerubahan::class, 'bosda_penganggaran_id');
    }

    public function kwitansis()
    {
        return $this->hasMany(BosdaKwitansi::class, 'bosda_penganggaran_id');
    }

    public function penarikanTunais()
    {
        return $this->hasMany(BosdaPenarikanTunai::class, 'bosda_penganggaran_id');
    }

    public function setorTunais()
    {
        return $this->hasMany(BosdaSetorTunai::class, 'bosda_penganggaran_id');
    }
}
