<div class="cover-section">
    @if (!empty($coverImageDataUri))
        <div class="cover-page-bleed">
            <img src="{{ $coverImageDataUri }}" alt="Cover {{ strtoupper($docType) }}">
        </div>
    @else
        <div class="cover-classic">
            <div class="cover-frame">
                <div class="cover-frame-inner">
                    <table style="width:100%;border-collapse:collapse;margin-top:8px;">
                        <tr>
                            <td style="width:22%;text-align:center;vertical-align:middle;border:none;">
                                @if (!empty($logoDaerahDataUri))
                                    <img src="{{ $logoDaerahDataUri }}" style="max-height:70px;max-width:70px;" alt="Logo Daerah">
                                @endif
                            </td>
                            <td style="width:56%;text-align:center;vertical-align:middle;border:none;font-size:10pt;font-weight:bold;color:#0F294A;text-transform:uppercase;line-height:1.3;">
                                PEMERINTAH {{ $school['kabupaten_clean'] }}<br>
                                {{ $report->nama_dinas_kabupaten ?: 'DINAS PENDIDIKAN DAN KEBUDAYAAN' }}
                            </td>
                            <td style="width:22%;text-align:center;vertical-align:middle;border:none;">
                                @if (!empty($logoSekolahDataUri))
                                    <img src="{{ $logoSekolahDataUri }}" style="max-height:70px;max-width:70px;" alt="Logo Sekolah">
                                @endif
                            </td>
                        </tr>
                    </table>

                    <div class="cover-badge">DOKUMEN PERENCANAAN RESMI</div>

                    @if ($docType === 'rkjm')
                        <div class="cover-title">RENCANA KERJA<br>JANGKA MENENGAH (RKJM)</div>
                        <div class="cover-sub">Periode Tahun {{ $report->tahun_rkjm_mulai }}&ndash;{{ $report->tahun_rkjm_selesai }}</div>
                    @elseif ($docType === 'rkts')
                        <div class="cover-title">RENCANA KERJA TAHUNAN SEKOLAH<br>(RKTS / RKT)</div>
                        <div class="cover-sub">Dan Rancangan RKAS Tahun Anggaran {{ $plan->tahun_perencanaan }}</div>
                    @else
                        <div class="cover-title">LAPORAN PERENCANAAN<br>BERBASIS DATA (PBD)</div>
                        <div class="cover-sub">Identifikasi &ndash; Refleksi &ndash; Benahi, RKJM, RKTS/RKT, dan Rancangan RKAS</div>
                    @endif
                    <div class="cover-sub">Berdasarkan Rapor Pendidikan Tahun {{ $plan->tahun_rapor }}</div>

                    <div class="cover-divider"></div>

                    <div class="cover-year">
                        TAHUN ANGGARAN {{ $plan->tahun_perencanaan }}
                        @if (!empty($report->tahun_ajaran_label))
                            <div style="font-size:10.5pt;font-weight:normal;color:#334155;margin-top:4px;">Tahun Ajaran {{ $report->tahun_ajaran_label }}</div>
                        @endif
                    </div>

                    <div class="cover-school-box">
                        <div class="cover-school-name">{{ $school['nama_sekolah'] }}</div>
                        <div style="font-size:11pt;font-weight:bold;color:#334155;">NPSN {{ $school['npsn'] }}</div>
                        <div style="font-size:9.5pt;color:#475569;margin-top:4px;">{{ $school['alamat_lengkap'] }}</div>
                    </div>

                    <div class="cover-footer">
                        PEMERINTAH {{ $school['kabupaten_clean'] }}<br>
                        {{ $report->nama_dinas_kabupaten ?: 'DINAS PENDIDIKAN DAN KEBUDAYAAN' }}<br>
                        PROVINSI {{ $school['provinsi_clean'] }} &bull; {{ $plan->tahun_rapor }}
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
