<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SarprasRuangan extends Model
{
    use HasFactory;

    public const JENIS_RUANGAN = [
        'kelas' => 'Ruang Kelas',
        'guru' => 'Ruang Guru',
        'kepsek' => 'Ruang Kepala Sekolah',
        'tu' => 'Ruang TU / Admin',
        'perpustakaan' => 'Perpustakaan',
        'lab' => 'Laboratorium',
        'uks' => 'UKS',
        'ibadah' => 'Tempat Ibadah',
        'sanitasi' => 'Sanitasi / WC',
        'gudang' => 'Gudang',
        'lainnya' => 'Lainnya',
    ];

    public const KONDISI = [
        'baik' => 'Baik',
        'rusak_ringan' => 'Rusak Ringan',
        'rusak_sedang' => 'Rusak Sedang',
        'rusak_berat' => 'Rusak Berat',
    ];

    protected $table = 'sarpras_ruangans';

    protected $fillable = [
        'kode_ruangan',
        'nama_ruangan',
        'jenis_ruangan',
        'gedung',
        'lantai',
        'panjang_m',
        'lebar_m',
        'luas_m2',
        'kondisi_ruangan',
        'penanggung_jawab_ptk_id',
        'penanggung_jawab_nama',
        'penanggung_jawab_nip',
        'dapodik_signature',
        'is_active',
        'keterangan',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'panjang_m' => 'float',
            'lebar_m' => 'float',
            'luas_m2' => 'float',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $ruangan): void {
            if ($ruangan->luas_m2 === null && $ruangan->panjang_m !== null && $ruangan->lebar_m !== null) {
                $ruangan->luas_m2 = round((float) $ruangan->panjang_m * (float) $ruangan->lebar_m, 2);
            }
        });
    }

    public function penanggungJawabPtk(): BelongsTo
    {
        return $this->belongsTo(RefPtk::class, 'penanggung_jawab_ptk_id');
    }

    public function barangs(): HasMany
    {
        return $this->hasMany(SarprasBarang::class, 'ruangan_id');
    }

    public function activeBarangs(): HasMany
    {
        return $this->hasMany(SarprasBarang::class, 'ruangan_id')
            ->where('status_aset', '!=', SarprasBarang::STATUS_DIHAPUSKAN);
    }

    public function kebutuhans(): HasMany
    {
        return $this->hasMany(SarprasKebutuhan::class, 'ruangan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
