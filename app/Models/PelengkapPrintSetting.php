<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class PelengkapPrintSetting extends Model
{
    public const COLUMN_KWITANSI = 'kwitansi_show_toko_penerima';

    public const COLUMN_TANDA_TERIMA = 'tanda_terima_show_toko_penerima';

    protected $table = 'pelengkap_print_settings';

    protected $fillable = [
        self::COLUMN_KWITANSI,
        self::COLUMN_TANDA_TERIMA,
    ];

    /** @var array<string, string> */
    protected $casts = [
        self::COLUMN_KWITANSI => 'boolean',
        self::COLUMN_TANDA_TERIMA => 'boolean',
    ];

    public static function current(): self
    {
        if (! Schema::hasTable('pelengkap_print_settings')) {
            return new self([
                self::COLUMN_KWITANSI => false,
                self::COLUMN_TANDA_TERIMA => false,
            ]);
        }

        return self::query()->first() ?? new self([
            self::COLUMN_KWITANSI => false,
            self::COLUMN_TANDA_TERIMA => false,
        ]);
    }

    public static function showTokoPenerimaForKwitansi(): bool
    {
        return (bool) self::current()->kwitansi_show_toko_penerima;
    }

    public static function showTokoPenerimaForTandaTerima(): bool
    {
        return (bool) self::current()->tanda_terima_show_toko_penerima;
    }

    public static function updateFlag(string $column, bool $enabled): self
    {
        if (! in_array($column, [self::COLUMN_KWITANSI, self::COLUMN_TANDA_TERIMA], true)) {
            throw new InvalidArgumentException("Kolom pengaturan tidak dikenal: {$column}");
        }

        $record = self::query()->first();
        if (! $record) {
            $record = new self([
                self::COLUMN_KWITANSI => false,
                self::COLUMN_TANDA_TERIMA => false,
            ]);
        }

        $record->{$column} = $enabled;
        $record->save();

        return $record;
    }
}
