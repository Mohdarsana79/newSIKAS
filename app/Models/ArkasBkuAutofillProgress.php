<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ArkasBkuAutofillProgress extends Model
{
    use HasFactory;

    public const STATUS_DONE = 'done';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_PENDING = 'pending';

    public const STATUS_STALE = 'stale';

    protected $table = 'arkas_bku_autofill_progress';

    protected $fillable = [
        'variant',
        'penganggaran_id',
        'bulan',
        'item_key',
        'item_fingerprint',
        'status',
        'device_name',
        'marked_at',
    ];

    protected function casts(): array
    {
        return [
            'penganggaran_id' => 'integer',
            'bulan' => 'integer',
            'marked_at' => 'datetime',
        ];
    }
}
