<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SarprasMutasi extends Model
{
    use HasFactory;

    public const JENIS_PEROLEHAN = 'perolehan';

    public const JENIS_PINDAH_RUANGAN = 'pindah_ruangan';

    public const JENIS_UBAH_KONDISI = 'ubah_kondisi';

    public const JENIS_PERBAIKAN = 'perbaikan';

    public const JENIS_PENGHAPUSAN = 'penghapusan';

    public const JENIS_PEMULIHAN = 'pemulihan';

    public const JENIS_LABELS = [
        self::JENIS_PEROLEHAN => 'Perolehan Baru',
        self::JENIS_PINDAH_RUANGAN => 'Pindah Ruangan',
        self::JENIS_UBAH_KONDISI => 'Ubah Kondisi',
        self::JENIS_PERBAIKAN => 'Perbaikan',
        self::JENIS_PENGHAPUSAN => 'Penghapusan / Arsip',
        self::JENIS_PEMULIHAN => 'Pemulihan Aset',
    ];

    protected $table = 'sarpras_mutasis';

    protected $fillable = [
        'barang_id',
        'barang_tujuan_id',
        'jenis_mutasi',
        'tanggal_mutasi',
        'dari_ruangan_id',
        'ke_ruangan_id',
        'jumlah_diproses',
        'kondisi_sebelum',
        'kondisi_sesudah',
        'biaya_perbaikan',
        'no_dokumen',
        'catatan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mutasi' => 'date:Y-m-d',
            'jumlah_diproses' => 'integer',
            'biaya_perbaikan' => 'float',
        ];
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(SarprasBarang::class, 'barang_id');
    }

    public function barangTujuan(): BelongsTo
    {
        return $this->belongsTo(SarprasBarang::class, 'barang_tujuan_id');
    }

    public function dariRuangan(): BelongsTo
    {
        return $this->belongsTo(SarprasRuangan::class, 'dari_ruangan_id');
    }

    public function keRuangan(): BelongsTo
    {
        return $this->belongsTo(SarprasRuangan::class, 'ke_ruangan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
