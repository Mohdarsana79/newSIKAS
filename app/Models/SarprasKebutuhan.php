<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SarprasKebutuhan extends Model
{
    use HasFactory;

    public const JENIS_PENGADAAN_BARU = 'pengadaan_baru';

    public const JENIS_PENGGANTIAN_RUSAK = 'penggantian_rusak';

    public const JENIS_REHABILITASI_RUANG = 'rehabilitasi_ruang';

    public const JENIS_PEMELIHARAAN = 'pemeliharaan';

    public const JENIS_LABELS = [
        self::JENIS_PENGADAAN_BARU => 'Pengadaan Baru',
        self::JENIS_PENGGANTIAN_RUSAK => 'Penggantian Rusak Berat',
        self::JENIS_REHABILITASI_RUANG => 'Rehabilitasi Ruang',
        self::JENIS_PEMELIHARAAN => 'Pemeliharaan',
    ];

    public const PRIORITAS_LABELS = [
        'tinggi' => 'Tinggi',
        'sedang' => 'Sedang',
        'rendah' => 'Rendah',
    ];

    public const STATUS_USULAN = 'usulan';

    public const STATUS_DISETUJUI = 'disetujui';

    public const STATUS_MASUK_PBD = 'masuk_pbd';

    public const STATUS_TEREALISASI = 'terealisasi';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_LABELS = [
        self::STATUS_USULAN => 'Usulan',
        self::STATUS_DISETUJUI => 'Disetujui',
        self::STATUS_MASUK_PBD => 'Masuk PBD ARKAS',
        self::STATUS_TEREALISASI => 'Terealisasi',
        self::STATUS_DITOLAK => 'Ditolak',
    ];

    protected $table = 'sarpras_kebutuhans';

    protected $fillable = [
        'tahun_rencana',
        'ruangan_id',
        'barang_referensi_id',
        'jenis_kebutuhan',
        'kategori_kib',
        'nama_kebutuhan',
        'spesifikasi',
        'volume',
        'satuan',
        'estimasi_harga_satuan',
        'estimasi_total',
        'id_barang_ssh',
        'kode_rekening_ref',
        'sumber_dana_rencana',
        'prioritas',
        'alasan_kebutuhan',
        'foto_kondisi_path',
        'status',
        'pbd_plan_id',
        'pbd_arkas_item_id',
        'created_by',
        'updated_by',
    ];

    protected $appends = ['foto_kondisi_url'];

    protected function casts(): array
    {
        return [
            'tahun_rencana' => 'integer',
            'volume' => 'float',
            'estimasi_harga_satuan' => 'float',
            'estimasi_total' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->estimasi_total = round((float) $item->volume * (float) $item->estimasi_harga_satuan, 2);
        });
    }

    public function getFotoKondisiUrlAttribute(): ?string
    {
        if (! $this->foto_kondisi_path || ! $this->id) {
            return null;
        }

        return route('sarpras.kebutuhan.foto', [
            'kebutuhan' => $this->id,
            'v' => substr(md5($this->foto_kondisi_path), 0, 8),
        ]);
    }

    public function ruangan(): BelongsTo
    {
        return $this->belongsTo(SarprasRuangan::class, 'ruangan_id');
    }

    public function barangReferensi(): BelongsTo
    {
        return $this->belongsTo(SarprasBarang::class, 'barang_referensi_id');
    }

    public function pbdPlan(): BelongsTo
    {
        return $this->belongsTo(PbdPlan::class, 'pbd_plan_id');
    }

    public function pbdArkasItem(): BelongsTo
    {
        return $this->belongsTo(PbdArkasItem::class, 'pbd_arkas_item_id');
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
