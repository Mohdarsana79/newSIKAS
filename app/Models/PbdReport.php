<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PbdReport extends Model
{
    use HasFactory;

    public const MODE_TEMPLATE = 'template';

    public const MODE_AI = 'ai';

    public const MODE_HYBRID = 'hybrid';

    public const COVER_MODE_INTERACTIVE = 'interactive';

    public const COVER_MODE_CLASSIC = 'classic';

    public const DOC_PBD = 'pbd';

    public const DOC_RKJM = 'rkjm';

    public const DOC_RKTS = 'rkts';

    /** @var array<int, string> */
    public const VALID_DOC_TYPES = [
        self::DOC_PBD,
        self::DOC_RKJM,
        self::DOC_RKTS,
    ];

    /** @var array<int, string> */
    public const SECTION_KEYS = [
        'intro_analysis',
        'rkjm',
        'rkt_programs',
        'monev_closing',
    ];

    /** @var array<string, bool> */
    public const DEFAULT_LAMPIRAN_CONFIG = [
        'lampiran_1' => true,
        'lampiran_2' => true,
        'lampiran_3' => true,
        'lampiran_4' => true,
        'lampiran_5' => true,
        'lampiran_6' => true,
    ];

    protected $table = 'pbd_reports';

    protected $fillable = [
        'pbd_plan_id',
        'generation_mode',
        'cover_mode',
        'tahun_rkjm_mulai',
        'tahun_rkjm_selesai',
        'tahun_ajaran_label',
        'nama_dinas_kabupaten',
        'pengawas_nama',
        'pengawas_nip',
        'kadis_nama',
        'kadis_nip',
        'sections_json',
        'lampiran_config_json',
        'cover_config_json',
        'cover_images_json',
        'ai_generated_sections',
        'generated_at',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun_rkjm_mulai' => 'integer',
            'tahun_rkjm_selesai' => 'integer',
            'sections_json' => 'array',
            'lampiran_config_json' => 'array',
            'cover_config_json' => 'array',
            'cover_images_json' => 'array',
            'ai_generated_sections' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function useKopSuratPengesahan(): bool
    {
        $cfg = is_array($this->cover_config_json) ? $this->cover_config_json : [];

        return (bool) ($cfg['use_kop_surat_pengesahan'] ?? true);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PbdPlan::class, 'pbd_plan_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  array<string, mixed>|null  $override
     * @return array<string, bool>
     */
    public function resolvedLampiranConfig(?array $override = null): array
    {
        $config = self::DEFAULT_LAMPIRAN_CONFIG;
        $stored = is_array($this->lampiran_config_json) ? $this->lampiran_config_json : [];

        foreach (array_keys($config) as $key) {
            if (array_key_exists($key, $stored)) {
                $config[$key] = (bool) $stored[$key];
            }
            if (is_array($override) && array_key_exists($key, $override)) {
                $config[$key] = filter_var($override[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $override[$key];
            }
        }

        return $config;
    }
}
