<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArkasAutofillProgress extends Model
{
    public const STATUS_DONE = 'done';

    public const STATUS_SKIPPED = 'skipped';

    protected $table = 'arkas_autofill_progress';

    protected $fillable = [
        'variant',
        'penganggaran_id',
        'mode',
        'pergeseran_id',
        'item_key',
        'item_fingerprint',
        'status',
        'device_name',
        'marked_at',
    ];

    protected $casts = [
        'penganggaran_id' => 'integer',
        'pergeseran_id' => 'integer',
        'marked_at' => 'datetime',
    ];
}
