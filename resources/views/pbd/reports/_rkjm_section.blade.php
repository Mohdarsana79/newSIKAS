@php
    $y1 = $report->tahun_rkjm_mulai;
    $babLabel = $babLabel ?? 'BAB III';
    $mode = $mode ?? 'full'; // full | swot_only | visi_sasaran | roadmap_anggaran
    $swot = $rkjm['swot'] ?? [];
    $hasSasaran = !empty($rkjm['sasaran_empat_tahun']);
@endphp

@if ($mode === 'full')
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="bab3">{{ $babLabel }}<br>RENCANA KERJA JANGKA MENENGAH (RKJM) {{ $y1 }}&ndash;{{ $report->tahun_rkjm_selesai }}</div>
@endif

@if ($mode === 'visi_sasaran')
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="bab3">{{ $babLabel }}<br>VISI, MISI, TUJUAN, DAN SASARAN {{ $y1 }}&ndash;{{ $report->tahun_rkjm_selesai }}</div>
@endif

@if (in_array($mode, ['full', 'visi_sasaran'], true))
    <h3 data-toc-id="bab3_a">A. Visi</h3>
    <div class="box-center">&ldquo;{{ $rkjm['visi'] ?? '-' }}&rdquo;</div>

    <h3 data-toc-id="bab3_b">B. Misi</h3>
    <ol>
        @foreach ($rkjm['misi'] ?? [] as $m)
            <li>{{ $m }}</li>
        @endforeach
    </ol>

    <h3 data-toc-id="bab3_c">C. Tujuan Empat Tahun</h3>
    <ol>
        @foreach ($rkjm['tujuan_empat_tahun'] ?? [] as $tj)
            <li>{{ $tj }}</li>
        @endforeach
    </ol>
@endif

@if (in_array($mode, ['full', 'swot_only'], true))
    <h3 data-toc-id="{{ $mode === 'swot_only' ? 'bab2_swot' : 'bab3_d' }}">D. Analisis Lingkungan Strategis (SWOT)</h3>
    <table class="data">
        <thead>
            <tr><th style="width:50%;">Kekuatan (Strengths)</th><th style="width:50%;">Kelemahan (Weaknesses)</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><ul>@foreach ($swot['kekuatan'] ?? [] as $x)<li>{{ $x }}</li>@endforeach</ul></td>
                <td><ul>@foreach ($swot['kelemahan'] ?? [] as $x)<li>{{ $x }}</li>@endforeach</ul></td>
            </tr>
        </tbody>
        <thead>
            <tr><th>Peluang (Opportunities)</th><th>Ancaman (Threats)</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><ul>@foreach ($swot['peluang'] ?? [] as $x)<li>{{ $x }}</li>@endforeach</ul></td>
                <td><ul>@foreach ($swot['ancaman'] ?? [] as $x)<li>{{ $x }}</li>@endforeach</ul></td>
            </tr>
        </tbody>
    </table>

    @if (!empty($rkjm['strategi_swot']))
        <h3>Strategi Pengembangan Berdasarkan SWOT</h3>
        <table class="data">
            <thead>
                <tr><th style="width:28%;">Strategi</th><th style="width:72%;">Arah Pengembangan</th></tr>
            </thead>
            <tbody>
                @foreach ($rkjm['strategi_swot'] as $row)
                    <tr><td class="text-bold">{{ $row['label'] }}</td><td>{{ $row['arah'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif

@if (in_array($mode, ['full', 'visi_sasaran'], true) && $hasSasaran)
    <h3 data-toc-id="bab3_e">{{ $mode === 'visi_sasaran' ? 'D.' : 'E.' }} Sasaran dan Indikator Kinerja {{ $y1 }}&ndash;{{ $report->tahun_rkjm_selesai }}</h3>
    <table class="data" style="font-size:8pt;">
        <thead>
            <tr>
                <th style="width:9%;">Kode</th>
                <th style="width:39%;">Indikator</th>
                <th style="width:12%;">Baseline</th>
                <th style="width:10%;">{{ $y1 }}</th>
                <th style="width:10%;">{{ $y1 + 1 }}</th>
                <th style="width:10%;">{{ $y1 + 2 }}</th>
                <th style="width:10%;">{{ $y1 + 3 }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rkjm['sasaran_empat_tahun'] as $row)
                <tr>
                    <td class="text-center">{{ $row['kode'] }}</td>
                    <td>{{ $row['indikator'] }}</td>
                    <td class="text-center">{{ $row['baseline'] }}</td>
                    <td class="text-center">{{ $row['y1'] }}</td>
                    <td class="text-center">{{ $row['y2'] }}</td>
                    <td class="text-center">{{ $row['y3'] }}</td>
                    <td class="text-center">{{ $row['y4'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($mode === 'roadmap_anggaran')
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="bab4">{{ $babLabel }}<br>PETA JALAN PROGRAM DAN ARAH ANGGARAN {{ $y1 }}&ndash;{{ $report->tahun_rkjm_selesai }}</div>
@endif

@if (in_array($mode, ['full', 'roadmap_anggaran'], true))
    <h3 data-toc-id="{{ $mode === 'roadmap_anggaran' ? 'bab4_peta' : 'bab3_f' }}">{{ $mode === 'roadmap_anggaran' ? 'A.' : ($hasSasaran ? 'F.' : 'E.') }} Peta Jalan Program</h3>
    <table class="data" style="font-size:8pt;">
        <thead>
            <tr>
                <th style="width:20%;">Bidang</th>
                <th style="width:20%;">{{ $y1 }}</th>
                <th style="width:20%;">{{ $y1 + 1 }}</th>
                <th style="width:20%;">{{ $y1 + 2 }}</th>
                <th style="width:20%;">{{ $y1 + 3 }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rkjm['peta_jalan'] ?? [] as $row)
                <tr>
                    <td class="text-bold">{{ $row['bidang'] }}</td>
                    <td>{{ $row['y1'] }}</td>
                    <td>{{ $row['y2'] }}</td>
                    <td>{{ $row['y3'] }}</td>
                    <td>{{ $row['y4'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3 data-toc-id="{{ $mode === 'roadmap_anggaran' ? 'bab4_arah' : 'bab3_g' }}">{{ $mode === 'roadmap_anggaran' ? 'B.' : ($hasSasaran ? 'G.' : 'F.') }} Arah Anggaran Jangka Menengah</h3>
    <p class="indent">{{ $rkjm['arah_anggaran'] ?? '' }}</p>
@endif
