<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SarprasBarang extends Model
{
    use HasFactory;

    public const TRACKING_BATCH = 'batch';

    public const TRACKING_UNIT = 'unit';

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_DIUSULKAN_HAPUS = 'diusulkan_hapus';

    public const STATUS_DIHAPUSKAN = 'dihapuskan';

    public const KATEGORI_KIB = [
        'kib_a' => 'KIB A – Tanah',
        'kib_b' => 'KIB B – Peralatan & Mesin',
        'kib_c' => 'KIB C – Gedung & Bangunan',
        'kib_d' => 'KIB D – Jalan, Irigasi & Jaringan',
        'kib_e' => 'KIB E – Aset Tetap Lainnya',
        'ekstrakomptabel' => 'Ekstrakomptabel (KIR)',
    ];

    public const ASAL_PEROLEHAN = [
        'bosp_reguler' => 'BOSP Reguler',
        'bosp_kinerja' => 'BOSP Kinerja',
        'silpa' => 'SiLPA BOSP Reguler',
        'kinerja_silpa' => 'SiLPA BOSP Kinerja',
        'bosda' => 'BOS Daerah',
        'dak' => 'DAK Fisik',
        'blockgrant' => 'Blockgrant / Bantuan',
        'hibah' => 'Hibah',
        'komite' => 'Komite Sekolah',
        'lainnya' => 'Lainnya',
    ];

    protected $table = 'sarpras_barangs';

    protected $fillable = [
        'ruangan_id',
        'kode_barang',
        'kategori_kib',
        'tracking_mode',
        'register_awal',
        'register_akhir',
        'nama_barang',
        'merk_model',
        'no_seri_pabrik',
        'ukuran',
        'bahan',
        'tahun_perolehan',
        'asal_perolehan',
        'harga_satuan',
        'total_harga',
        'jumlah_total',
        'jumlah_baik',
        'jumlah_rusak_ringan',
        'jumlah_rusak_berat',
        'status_aset',
        'qr_token',
        'foto_path',
        'source_type',
        'source_variant',
        'source_bku_id',
        'source_bku_detail_id',
        'no_bukti_perolehan',
        'dapodik_signature',
        'keterangan',
        'created_by',
        'updated_by',
    ];

    protected $appends = ['register_label', 'foto_url'];

    protected function casts(): array
    {
        return [
            'register_awal' => 'integer',
            'register_akhir' => 'integer',
            'tahun_perolehan' => 'integer',
            'harga_satuan' => 'float',
            'total_harga' => 'float',
            'jumlah_total' => 'integer',
            'jumlah_baik' => 'integer',
            'jumlah_rusak_ringan' => 'integer',
            'jumlah_rusak_berat' => 'integer',
            'source_bku_id' => 'integer',
            'source_bku_detail_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $barang): void {
            if (empty($barang->qr_token)) {
                do {
                    $token = Str::random(16);
                } while (self::where('qr_token', $token)->exists());
                $barang->qr_token = $token;
            }
        });

        static::saving(function (self $barang): void {
            $baik = max(0, (int) $barang->jumlah_baik);
            $rr = max(0, (int) $barang->jumlah_rusak_ringan);
            $rb = max(0, (int) $barang->jumlah_rusak_berat);
            $sum = $baik + $rr + $rb;

            if ($barang->tracking_mode === self::TRACKING_UNIT) {
                if ($sum !== 1) {
                    throw new InvalidArgumentException('Mode unit wajib memiliki tepat 1 fisik barang (B/RR/RB).');
                }
                $barang->jumlah_total = 1;
                $barang->register_akhir = max(1, (int) $barang->register_awal);
            } else {
                if ($sum < 1) {
                    throw new InvalidArgumentException('Jumlah barang minimal 1 unit.');
                }
                $barang->jumlah_total = $sum;
                if ((int) $barang->register_akhir < (int) $barang->register_awal) {
                    $barang->register_akhir = (int) $barang->register_awal + $sum - 1;
                }
            }

            $barang->jumlah_baik = $baik;
            $barang->jumlah_rusak_ringan = $rr;
            $barang->jumlah_rusak_berat = $rb;
            $barang->total_harga = round($barang->jumlah_total * (float) $barang->harga_satuan, 2);
        });
    }

    public function registerLabel(): string
    {
        $awal = str_pad((string) $this->register_awal, 4, '0', STR_PAD_LEFT);
        $akhir = str_pad((string) $this->register_akhir, 4, '0', STR_PAD_LEFT);

        return $awal === $akhir ? $awal : "{$awal}–{$akhir}";
    }

    public function getRegisterLabelAttribute(): string
    {
        return $this->registerLabel();
    }

    public function getFotoUrlAttribute(): ?string
    {
        if (! $this->foto_path || ! $this->qr_token) {
            return null;
        }

        return route('sarpras.label.foto', [
            'token' => $this->qr_token,
            'v' => substr(md5($this->foto_path), 0, 8),
        ]);
    }

    public function kondisiSummary(): string
    {
        return "B:{$this->jumlah_baik}, RR:{$this->jumlah_rusak_ringan}, RB:{$this->jumlah_rusak_berat}";
    }

    public function ruangan(): BelongsTo
    {
        return $this->belongsTo(SarprasRuangan::class, 'ruangan_id');
    }

    public function mutasis(): HasMany
    {
        return $this->hasMany(SarprasMutasi::class, 'barang_id')->orderByDesc('tanggal_mutasi')->orderByDesc('id');
    }

    public function kebutuhans(): HasMany
    {
        return $this->hasMany(SarprasKebutuhan::class, 'barang_referensi_id');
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
