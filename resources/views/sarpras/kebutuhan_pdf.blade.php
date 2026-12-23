<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Usulan Kebutuhan Sarpras</title>
    <style>
        @page { size: A4 portrait; margin: 1.5cm 1.3cm 1.5cm 1.3cm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5pt; color: #0F172A; margin: 0; padding: 0; }
        .doc-title { text-align: center; font-size: 12pt; font-weight: bold; color: #0F294A; margin: 8px 0 4px 0; text-transform: uppercase; }
        .sub { text-align: center; font-size: 8.5pt; color: #475569; margin-bottom: 10px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 7.5pt; }
        table.data th, table.data td { border: 0.5pt solid #475569; padding: 4px 4px; vertical-align: middle; }
        table.data th { background: #DCE6F1; color: #0F294A; font-weight: bold; text-align: center; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .tot td { background: #E2E8F0; font-weight: bold; color: #0F294A; }
        .sig { width: 100%; border-collapse: collapse; margin-top: 24px; page-break-inside: avoid; }
        .sig td { width: 50%; text-align: center; border: none; font-size: 8.5pt; }
        .sig-space { height: 48px; }
        .sig-name { font-weight: bold; text-decoration: underline; }
    </style>
</head>
<body>
    @if (!empty($sekolah))
        @include('partials.doc_kop_surat', ['sekolah' => $sekolah, 'docKey' => 'sarpras_keb', 'forceShow' => true])
    @endif

    <div class="doc-title">DAFTAR USULAN KEBUTUHAN SARPRAS {{ $tahunRencana ? "TAHUN {$tahunRencana}" : '' }}</div>
    <div class="sub">{{ $sekolah?->nama_sekolah ?? '' }} &bull; Dicetak: {{ now()->format('d/m/Y') }}</div>

    <table class="data">
        <thead>
            <tr>
                <th style="width:4%;">No</th>
                <th style="width:22%;">Kebutuhan &amp; Spesifikasi</th>
                <th style="width:13%;">Ruangan</th>
                <th style="width:12%;">Jenis</th>
                <th style="width:9%;">Vol / Sat</th>
                <th style="width:12%;">Estimasi Total (Rp)</th>
                <th style="width:11%;">Sumber Dana</th>
                <th style="width:8%;">Prioritas</th>
                <th style="width:9%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @php $grand = 0; @endphp
            @forelse ($kebutuhans as $i => $k)
                @php $grand += (float) $k->estimasi_total; @endphp
                <tr>
                    <td class="tc">{{ $i + 1 }}</td>
                    <td><strong>{{ $k->nama_kebutuhan }}</strong>@if($k->spesifikasi)<br><span style="color:#475569;">{{ $k->spesifikasi }}</span>@endif</td>
                    <td>{{ $k->ruangan?->nama_ruangan ?? '-' }}</td>
                    <td class="tc">{{ \App\Models\SarprasKebutuhan::JENIS_LABELS[$k->jenis_kebutuhan] ?? $k->jenis_kebutuhan }}</td>
                    <td class="tc">{{ number_format((float) $k->volume, 0, ',', '.') }} {{ $k->satuan }}</td>
                    <td class="tr">{{ number_format((float) $k->estimasi_total, 0, ',', '.') }}</td>
                    <td class="tc">{{ $k->sumber_dana_rencana }}</td>
                    <td class="tc">{{ \App\Models\SarprasKebutuhan::PRIORITAS_LABELS[$k->prioritas] ?? $k->prioritas }}</td>
                    <td class="tc">{{ \App\Models\SarprasKebutuhan::STATUS_LABELS[$k->status] ?? $k->status }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="tc" style="padding:12px;">Belum ada usulan kebutuhan sarpras.</td></tr>
            @endforelse
            <tr class="tot">
                <td colspan="5" class="tr">TOTAL ESTIMASI ANGGARAN</td>
                <td class="tr">{{ number_format($grand, 0, ',', '.') }}</td>
                <td colspan="3"></td>
            </tr>
        </tbody>
    </table>

    <table class="sig">
        <tr>
            <td>
                Mengetahui,<br>Kepala Sekolah
                <div class="sig-space"></div>
                <span class="sig-name">{{ $penganggaran?->kepala_sekolah ?: '(........................................)' }}</span><br>
                @if (!empty($penganggaran?->nip_kepala_sekolah))
                    {{ $penganggaran->jenis_nip_kepala_sekolah ?: 'NIP' }} {{ $penganggaran->nip_kepala_sekolah }}
                @endif
            </td>
            <td>
                {{ $sekolah?->kecamatan ? preg_replace('/^Kec\.\s*/i', '', $sekolah->kecamatan) : '........................' }}, {{ now()->translatedFormat('d F Y') }}<br>
                {{ $sekolah?->pengurus_barang_jabatan ?: 'Pengurus Barang / Tim Sarpras' }}
                <div class="sig-space"></div>
                @if (!empty($sekolah?->pengurus_barang_nama))
                    <span class="sig-name">{{ $sekolah->pengurus_barang_nama }}</span><br>
                    @if (!empty($sekolah->pengurus_barang_nip))
                        {{ $sekolah->pengurus_barang_jenis_id ?: 'NIP' }} {{ $sekolah->pengurus_barang_nip }}
                    @endif
                @else
                    <span class="sig-name">{{ $penganggaran?->bendahara ?: '(........................................)' }}</span><br>
                    @if (!empty($penganggaran?->nip_bendahara))
                        NIP {{ $penganggaran->nip_bendahara }}
                    @endif
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
