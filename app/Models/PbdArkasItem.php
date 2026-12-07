<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PbdArkasItem extends Model
{
    use HasFactory;

    protected $table = 'pbd_arkas_items';

    protected $fillable = [
        'pbd_plan_id',
        'rkjp_item_id',
        'kegiatan_benahi',
        'penjelasan_implementasi',
        'kegiatan_arkas',
        'kode_kegiatan_ref',
        'uraian_kegiatan_arkas',
        'kode_rekening_ref',
        'id_barang_ssh',
        'uraian_sikas',
        'bulan_dianggarkan',
        'jumlah',
        'satuan',
        'harga_satuan',
        'total',
        'sumber_input',
        'urutan',
    ];

    public function formattedUraianArkas(): string
    {
        return $this->appendKodeRekening(trim((string) $this->uraian_kegiatan_arkas));
    }

    public function resolvedUraianSikas(): string
    {
        $sikas = trim((string) ($this->uraian_sikas ?? ''));

        return $sikas !== '' ? $sikas : trim((string) $this->uraian_kegiatan_arkas);
    }

    public function formattedUraianSikas(): string
    {
        return $this->appendKodeRekening($this->resolvedUraianSikas());
    }

    private function appendKodeRekening(string $text): string
    {
        $rek = trim((string) ($this->kode_rekening_ref ?? ''));
        if ($rek === '' || str_contains($text, "({$rek})")) {
            return $text;
        }

        return "{$text} ({$rek})";
    }

    protected function casts(): array
    {
        return [
            'jumlah' => 'float',
            'harga_satuan' => 'float',
            'total' => 'float',
            'urutan' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->total = round((float) $item->jumlah * (float) $item->harga_satuan, 2);
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PbdPlan::class, 'pbd_plan_id');
    }

    public function rkjpItem(): BelongsTo
    {
        return $this->belongsTo(PbdRkjpItem::class, 'rkjp_item_id');
    }
}
