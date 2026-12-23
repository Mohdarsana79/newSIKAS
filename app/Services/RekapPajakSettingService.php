<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RekapPajakSettingService
{
    private const TABLE = 'rekap_pajak_settings';

    /**
     * @var array{nonaktifkan_pajak_bkp_tunai: bool, nonaktifkan_pajak_bkp_bank: bool, sesuaikan_setor_pajak_tanggal_belanja: bool}|null
     */
    private ?array $cached = null;

    /**
     * @return array{nonaktifkan_pajak_bkp_tunai: bool, nonaktifkan_pajak_bkp_bank: bool, sesuaikan_setor_pajak_tanggal_belanja: bool}
     */
    public function defaults(): array
    {
        return [
            'nonaktifkan_pajak_bkp_tunai' => false,
            'nonaktifkan_pajak_bkp_bank' => false,
            'sesuaikan_setor_pajak_tanggal_belanja' => false,
        ];
    }

    /**
     * Ambil pengaturan pajak global (memoized per-request, aman bila tabel belum dimigrasi).
     *
     * @return array{nonaktifkan_pajak_bkp_tunai: bool, nonaktifkan_pajak_bkp_bank: bool, sesuaikan_setor_pajak_tanggal_belanja: bool}
     */
    public function get(): array
    {
        if ($this->cached !== null) {
            return $this->cached;
        }

        try {
            if (! Schema::hasTable(self::TABLE)) {
                return $this->cached = $this->defaults();
            }

            $row = DB::table(self::TABLE)->orderBy('id')->first();
            if (! $row) {
                return $this->cached = $this->defaults();
            }

            return $this->cached = [
                'nonaktifkan_pajak_bkp_tunai' => (bool) ($row->nonaktifkan_pajak_bkp_tunai ?? false),
                'nonaktifkan_pajak_bkp_bank' => (bool) ($row->nonaktifkan_pajak_bkp_bank ?? false),
                'sesuaikan_setor_pajak_tanggal_belanja' => (bool) ($row->sesuaikan_setor_pajak_tanggal_belanja ?? false),
            ];
        } catch (\Throwable) {
            return $this->defaults();
        }
    }

    /**
     * Simpan pengaturan pajak global ke database.
     *
     * @param  array<string, mixed>  $input
     * @return array{nonaktifkan_pajak_bkp_tunai: bool, nonaktifkan_pajak_bkp_bank: bool, sesuaikan_setor_pajak_tanggal_belanja: bool}
     */
    public function update(array $input): array
    {
        $payload = [
            'nonaktifkan_pajak_bkp_tunai' => (bool) ($input['nonaktifkan_pajak_bkp_tunai'] ?? false),
            'nonaktifkan_pajak_bkp_bank' => (bool) ($input['nonaktifkan_pajak_bkp_bank'] ?? false),
            'sesuaikan_setor_pajak_tanggal_belanja' => (bool) ($input['sesuaikan_setor_pajak_tanggal_belanja'] ?? false),
        ];

        $now = now();
        $existing = DB::table(self::TABLE)->orderBy('id')->first();

        if ($existing) {
            DB::table(self::TABLE)->where('id', $existing->id)->update(array_merge($payload, [
                'updated_at' => $now,
            ]));
        } else {
            DB::table(self::TABLE)->insert(array_merge($payload, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }

        $this->cached = $payload;

        return $payload;
    }

    public function clearCache(): void
    {
        $this->cached = null;
    }

    public function isHidePajakBkpTunai(): bool
    {
        return $this->get()['nonaktifkan_pajak_bkp_tunai'];
    }

    public function isHidePajakBkpBank(): bool
    {
        return $this->get()['nonaktifkan_pajak_bkp_bank'];
    }

    public function isSyncSetorPajakTanggalBelanja(): bool
    {
        return $this->get()['sesuaikan_setor_pajak_tanggal_belanja'];
    }

    /**
     * Nama kolom tanggal yang digunakan untuk penyetoran pajak pada laporan.
     */
    public function setorPajakDateColumn(): string
    {
        return $this->isSyncSetorPajakTanggalBelanja() ? 'tanggal_transaksi' : 'tanggal_lapor';
    }

    /**
     * Nama kolom tanggal yang digunakan untuk penyetoran pajak daerah pada laporan.
     */
    public function setorPajakDaerahDateColumn(): string
    {
        return $this->isSyncSetorPajakTanggalBelanja() ? 'tanggal_transaksi' : 'tanggal_lapor_pajak_daerah';
    }
}
