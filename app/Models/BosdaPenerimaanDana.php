<?php

namespace App\Models;

use App\Models\Traits\HasPenerimaanDanaBehavior;
use Illuminate\Database\Eloquent\Model;

class BosdaPenerimaanDana extends Model
{
    use HasPenerimaanDanaBehavior;

    protected $table = 'bosda_penerimaan_danas';

    protected function penganggaranModelClass(): string
    {
        return BosdaPenganggaran::class;
    }

    protected function penganggaranForeignKey(): string
    {
        return 'bosda_penganggaran_id';
    }
}
