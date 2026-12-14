<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Pencatatan Penerbitan Cek Tabungan per varian & tahun penganggaran.
 *
 * Seluruh helper statis otomatis mengembalikan kosong / 0.0 apabila
 * flag `is_penerbitan_cek` pada penganggaran terkait bernilai false.
 */
class PenerbitanCek extends Model
{
    protected $table = 'penerbitan_ceks';

    protected $fillable = [
        'variant',
        'penganggaran_id',
        'tanggal',
        'keterangan',
        'mutasi_debit',
        'mutasi_kredit',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'mutasi_debit' => 'decimal:2',
        'mutasi_kredit' => 'decimal:2',
    ];

    public function scopeForPenganggaran(Builder $query, string $variant, int $penganggaranId): Builder
    {
        return $query->where('variant', $variant)
            ->where('penganggaran_id', $penganggaranId);
    }

    /**
     * Ambil seluruh entri aktif untuk penganggaran (atau kosong bila fitur non-aktif).
     *
     * @return Collection<int, self>
     */
    public static function activeRecords(string $variant, ?object $penganggaran): Collection
    {
        if (! $penganggaran || ! ($penganggaran->is_penerbitan_cek ?? false)) {
            return new Collection;
        }

        return static::query()
            ->forPenganggaran($variant, (int) $penganggaran->id)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * @return Collection<int, self>
     */
    public static function activeForMonth(string $variant, ?object $penganggaran, int $tahun, int $bulan): Collection
    {
        return static::activeRecords($variant, $penganggaran)
            ->filter(function (self $item) use ($tahun, $bulan): bool {
                $tgl = Carbon::parse($item->tanggal);

                return $tgl->year === $tahun && $tgl->month === $bulan;
            })
            ->values();
    }

    /**
     * @return Collection<int, self>
     */
    public static function activeForMonthRange(string $variant, ?object $penganggaran, int $tahun, int $bulanAwal, int $bulanAkhir): Collection
    {
        return static::activeRecords($variant, $penganggaran)
            ->filter(function (self $item) use ($tahun, $bulanAwal, $bulanAkhir): bool {
                $tgl = Carbon::parse($item->tanggal);

                return $tgl->year === $tahun
                    && $tgl->month >= $bulanAwal
                    && $tgl->month <= $bulanAkhir;
            })
            ->values();
    }

    /**
     * @param  array<int, int>  $months
     * @return Collection<int, self>
     */
    public static function activeForMonths(string $variant, ?object $penganggaran, int $tahun, array $months): Collection
    {
        $monthInts = array_map('intval', $months);

        return static::activeRecords($variant, $penganggaran)
            ->filter(function (self $item) use ($tahun, $monthInts): bool {
                $tgl = Carbon::parse($item->tanggal);

                return $tgl->year === $tahun && in_array($tgl->month, $monthInts, true);
            })
            ->values();
    }

    /**
     * Hitung total mutasi debit, kredit, dan selisih bersih (+ kredit - debit) dari koleksi.
     *
     * @param  Collection<int, self>  $records
     * @return array{debit: float, kredit: float, net: float}
     */
    private static function summarize(Collection $records): array
    {
        $debit = 0.0;
        $kredit = 0.0;

        foreach ($records as $item) {
            $debit += (float) $item->mutasi_debit;
            $kredit += (float) $item->mutasi_kredit;
        }

        return [
            'debit' => $debit,
            'kredit' => $kredit,
            'net' => $kredit - $debit,
        ];
    }

    public static function netBeforeMonth(string $variant, ?object $penganggaran, int $bulanTarget): float
    {
        $filtered = static::activeRecords($variant, $penganggaran)
            ->filter(fn (self $item): bool => Carbon::parse($item->tanggal)->month < $bulanTarget)
            ->values();

        return static::summarize($filtered)['net'];
    }

    public static function netForMonth(string $variant, ?object $penganggaran, int $tahun, int $bulan): float
    {
        return static::totalsForMonth($variant, $penganggaran, $tahun, $bulan)['net'];
    }

    /**
     * @return array{debit: float, kredit: float, net: float}
     */
    public static function totalsForMonth(string $variant, ?object $penganggaran, int $tahun, int $bulan): array
    {
        return static::summarize(static::activeForMonth($variant, $penganggaran, $tahun, $bulan));
    }

    /**
     * @param  array<int, int>  $months
     */
    public static function netForMonths(string $variant, ?object $penganggaran, int $tahun, array $months): float
    {
        return static::summarize(static::activeForMonths($variant, $penganggaran, $tahun, $months))['net'];
    }

    public static function netUpToDate(string $variant, ?object $penganggaran, string $tanggalBatas, bool $inclusive): float
    {
        $filtered = static::activeRecords($variant, $penganggaran)
            ->filter(function (self $item) use ($tanggalBatas, $inclusive): bool {
                $tgl = Carbon::parse($item->tanggal)->format('Y-m-d');

                return $inclusive ? ($tgl <= $tanggalBatas) : ($tgl < $tanggalBatas);
            })
            ->values();

        return static::summarize($filtered)['net'];
    }

    public static function netForPenganggaran(string $variant, ?object $penganggaran): float
    {
        return static::summarize(static::activeRecords($variant, $penganggaran))['net'];
    }
}
