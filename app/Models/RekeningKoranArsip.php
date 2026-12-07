<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RekeningKoranArsip extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'tahun_anggaran' => 'integer',
        'file_size' => 'integer',
    ];

    public function sekolah()
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
