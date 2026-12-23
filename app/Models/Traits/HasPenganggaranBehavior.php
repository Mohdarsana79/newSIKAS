<?php

namespace App\Models\Traits;

use App\Models\SekolahProfile;
use App\Models\User;
use App\Support\OfficialIdLabel;
use Carbon\Carbon;

/**
 * Shared behavior for all Penganggaran model variants.
 *
 * Used by: Penganggaran, KinerjaPenganggaran, SilpaPenganggaran, KinerjaSilpaPenganggaran
 *
 * Each model using this trait MUST define:
 *   - protected $table (Eloquent table name)
 *   - abstract methods for variant-specific relationships:
 *     - rkasForeignKey(), rkasModelClass()
 *     - penerimaanDanaModelClass(), penerimaanDanaForeignKey()
 *     - bukuKasUmumModelClass(), bukuKasUmumForeignKey()
 */
trait HasPenganggaranBehavior
{
    // ─── Abstract methods: each model MUST override ────────────────

    /** @return string The model class for RKAS (e.g. Rkas::class, KinerjaRkas::class) */
    abstract protected function rkasModelClass(): string;

    /** @return string The FK column on the rkas table pointing to this penganggaran */
    abstract protected function rkasForeignKey(): string;

    /** @return string The model class for PenerimaanDana variant */
    abstract protected function penerimaanDanaModelClass(): string;

    /** @return string The FK column on penerimaan_danas pointing to this penganggaran */
    abstract protected function penerimaanDanaForeignKey(): string;

    /** @return string The model class for BukuKasUmum variant */
    abstract protected function bukuKasUmumModelClass(): string;

    /** @return string The FK column on buku_kas_umums pointing to this penganggaran */
    abstract protected function bukuKasUmumForeignKey(): string;

    // ─── Boot hook ─────────────────────────────────────────────────

    protected static function bootHasPenganggaranBehavior(): void
    {
        static::retrieved(function ($penganggaran) {
            if (empty($penganggaran->sekolah_id)) {
                $sekolah = SekolahProfile::first();
                if ($sekolah) {
                    $penganggaran->sekolah_id = $sekolah->id;
                    $penganggaran->setRelation('sekolah', $sekolah);
                }
            }
        });
    }

    // ─── Fillable & Casts ──────────────────────────────────────────

    public function initializeHasPenganggaranBehavior(): void
    {
        $this->fillable = array_unique(array_merge($this->fillable ?? [], [
            'pagu_anggaran',
            'tahun_anggaran',
            'kepala_sekolah',
            'sk_kepala_sekolah',
            'bendahara',
            'sk_bendahara',
            'komite',
            'nip_kepala_sekolah',
            'jenis_nip_kepala_sekolah',
            'nip_bendahara',
            'jenis_nip_bendahara',
            'tanggal_cetak',
            'tanggal_perubahan',
            'tanggal_sk_kepala_sekolah',
            'tanggal_sk_bendahara',
            'sekolah_id',
            'is_trk_saldo_awal',
            'tanggal_trk_saldo_awal',
            'jumlah_trk_saldo_awal',
            'is_penerbitan_cek',
            'status_persetujuan',
            'diajukan_oleh',
            'tanggal_pengajuan',
            'catatan_pengajuan',
            'disahkan_otomatis',
            'persetujuan_oleh',
            'tanggal_persetujuan',
            'catatan_persetujuan',
            'status_persetujuan_perubahan',
            'diajukan_perubahan_oleh',
            'tanggal_pengajuan_perubahan',
            'catatan_pengajuan_perubahan',
            'disahkan_otomatis_perubahan',
            'persetujuan_perubahan_oleh',
            'tanggal_persetujuan_perubahan',
            'catatan_persetujuan_perubahan',
        ]));

        $this->casts = array_merge($this->casts ?? [], [
            'pagu_anggaran' => 'decimal:2',
            'tahun_anggaran' => 'integer',
            'tanggal_sk_kepala_sekolah' => 'date',
            'tanggal_sk_bendahara' => 'date',
            'is_trk_saldo_awal' => 'boolean',
            'tanggal_trk_saldo_awal' => 'date',
            'jumlah_trk_saldo_awal' => 'decimal:2',
            'is_penerbitan_cek' => 'boolean',
            'tanggal_pengajuan' => 'datetime',
            'disahkan_otomatis' => 'boolean',
            'tanggal_persetujuan' => 'datetime',
            'tanggal_pengajuan_perubahan' => 'datetime',
            'disahkan_otomatis_perubahan' => 'boolean',
            'tanggal_persetujuan_perubahan' => 'datetime',
        ]);
    }

    public function resolveJenisNipKepalaSekolah(): string
    {
        return OfficialIdLabel::normalize($this->jenis_nip_kepala_sekolah ?? null);
    }

    public function resolveJenisNipBendahara(): string
    {
        return OfficialIdLabel::normalize($this->jenis_nip_bendahara ?? null);
    }

    public function formatNipKepalaSekolah(string $fallback = '-'): string
    {
        return OfficialIdLabel::format($this->jenis_nip_kepala_sekolah ?? null, $this->nip_kepala_sekolah ?? null, $fallback);
    }

    public function formatNipBendahara(string $fallback = '-'): string
    {
        return OfficialIdLabel::format($this->jenis_nip_bendahara ?? null, $this->nip_bendahara ?? null, $fallback);
    }

    // ─── Relationships ─────────────────────────────────────────────

    public function sekolah()
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }

    public function persetujuanUser()
    {
        return $this->belongsTo(User::class, 'persetujuan_oleh');
    }

    public function diajukanUser()
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    public function persetujuanPerubahanUser()
    {
        return $this->belongsTo(User::class, 'persetujuan_perubahan_oleh');
    }

    public function diajukanPerubahanUser()
    {
        return $this->belongsTo(User::class, 'diajukan_perubahan_oleh');
    }

    public function rkas()
    {
        return $this->hasMany($this->rkasModelClass(), $this->rkasForeignKey());
    }

    public function penerimaanDanas()
    {
        return $this->hasMany($this->penerimaanDanaModelClass(), $this->penerimaanDanaForeignKey());
    }

    public function bukuKasUmums()
    {
        return $this->hasMany($this->bukuKasUmumModelClass(), $this->bukuKasUmumForeignKey());
    }

    // ─── Accessors ─────────────────────────────────────────────────

    public function getFormatTanggalCetakAttribute()
    {
        if ($this->tanggal_cetak) {
            return $this->formatTanggalIndonesia($this->tanggal_cetak);
        }

        return 'Belum diisi';
    }

    public function getFormatTanggalPerubahanAttribute()
    {
        if ($this->tanggal_perubahan) {
            return $this->formatTanggalIndonesia($this->tanggal_perubahan);
        }

        return 'Belum diisi';
    }

    public function getFormatTanggalSkKepsekAttribute()
    {
        return $this->tanggal_sk_kepala_sekolah
            ? $this->formatTanggalIndonesia($this->tanggal_sk_kepala_sekolah)
            : null;
    }

    public function getFormatTanggalSkBendaharaAttribute()
    {
        return $this->tanggal_sk_bendahara
            ? $this->formatTanggalIndonesia($this->tanggal_sk_bendahara)
            : null;
    }

    // ─── Business Logic ────────────────────────────────────────────

    public function getBulanStatus()
    {
        $months = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];

        $monthsMap = array_flip($months);

        // Get all BKU records grouped by month index (0-11)
        $bkuRecords = $this->bukuKasUmums()
            ->select('tanggal_transaksi', 'is_bunga_record', 'total_pajak', 'total_pajak_daerah', 'tanggal_lapor', 'ntpn', 'tanggal_lapor_pajak_daerah', 'nomor_bukti_lapor_pajak_daerah')
            ->get()
            ->groupBy(function ($item) {
                return Carbon::parse($item->tanggal_transaksi)->month - 1;
            });

        // Check if there is any Penerimaan Dana
        $hasPenerimaan = $this->penerimaanDanas()->exists();

        $status = [];
        $previousMonthClosed = $hasPenerimaan;

        foreach ($months as $index => $month) {
            // Special case for January if no penerimaan
            if ($index === 0 && ! $hasPenerimaan) {
                $status[$month] = 'disabled';
                $previousMonthClosed = false;

                continue;
            }

            // If previous month is not closed, this month is disabled
            if ($index > 0 && ! $previousMonthClosed) {
                $status[$month] = 'disabled';

                continue;
            }

            // Check records for this month
            $monthRecords = $bkuRecords->get($index);

            $isClosed = false;
            $hasData = false;

            if ($monthRecords && $monthRecords->count() > 0) {
                $hasData = true;
                $isClosed = $monthRecords->contains('is_bunga_record', true);
            }

            if ($isClosed) {
                // Check if any record has tax (central or local) not reported yet
                $hasUnreportedTax = $monthRecords->contains(function ($record) {
                    $hasPusat = (float) ($record->total_pajak ?? 0) > 0;
                    $isPusatReported = ! is_null($record->tanggal_lapor);
                    $hasDaerah = (float) ($record->total_pajak_daerah ?? 0) > 0;
                    $isDaerahReported = ! is_null($record->tanggal_lapor_pajak_daerah)
                        && trim((string) ($record->nomor_bukti_lapor_pajak_daerah ?? '')) !== '';

                    return ($hasPusat && ! $isPusatReported) || ($hasDaerah && ! $isDaerahReported);
                });

                if ($hasUnreportedTax) {
                    $status[$month] = 'lapor_pajak';
                } else {
                    $status[$month] = 'closed';
                }
                $previousMonthClosed = true;
            } elseif ($hasData) {
                $status[$month] = 'draft';
                $previousMonthClosed = false;
            } else {
                $status[$month] = 'empty';
                $previousMonthClosed = false;
            }
        }

        return $status;
    }

    // ─── Helpers ────────────────────────────────────────────────────

    private function formatTanggalIndonesia($date)
    {
        $bulan = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $date = Carbon::parse($date);

        return $date->day.' '.$bulan[$date->month].' '.$date->year;
    }
}
