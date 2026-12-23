@php
    $includeIrb = $includeIrb ?? true;
    $onlyPriority = $onlyPriority ?? false;
    $babLabel = $babLabel ?? 'BAB II';
    $babTitle = $onlyPriority
        ? 'RINGKASAN PRIORITAS PBD DAN IRB'
        : (($docType ?? 'pbd') === 'rkjm' ? 'ANALISIS KONDISI SEKOLAH DAN SWOT' : 'ANALISIS RAPOR PENDIDIKAN DAN IRB');
    $analysisByKode = [];
    foreach ($intro['indicator_analyses'] ?? [] as $an) {
        $analysisByKode[$an['kode']] = $an;
    }
    $subMap = $rapor['sub_indicators_map'] ?? [];
@endphp
<div class="page-break"></div>
<div class="chapter-heading" data-toc-id="bab2">{{ $babLabel }}<br>{{ $babTitle }}</div>

@if (!$onlyPriority)
    <h3 data-toc-id="bab2_a">A. Ringkasan Capaian Indikator Utama</h3>
    <table class="data">
        <thead>
            <tr>
                <th style="width:9%;">Kode</th>
                <th style="width:39%;">Indikator</th>
                <th style="width:14%;">Capaian</th>
                <th style="width:12%;">Skor {{ $plan->tahun_rapor }}</th>
                <th style="width:12%;">Skor Lalu</th>
                <th style="width:14%;">Perubahan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rapor['main_indicators'] ?? [] as $ind)
                <tr>
                    <td class="text-center">{{ $ind['kode_indikator'] ?? '-' }}</td>
                    <td>{{ $ind['nama_indikator'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['capaian_label'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['skor_sekarang'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['skor_tahun_lalu'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['perubahan_skor_label'] ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (!empty($chartDataUri))
        <div class="chart-wrap">
            <img src="{{ $chartDataUri }}" alt="Grafik Capaian Indikator Utama">
            <div class="small text-bold" style="margin-top:4px;">Gambar 2.1 Skor/persentase indikator utama {{ $plan->tahun_rapor }}</div>
        </div>
    @elseif (!empty($chartHtmlFallback))
        <div class="chart-wrap">
            {!! $chartHtmlFallback !!}
            <div class="small text-bold" style="margin-top:4px;">Gambar 2.1 Skor/persentase indikator utama {{ $plan->tahun_rapor }}</div>
        </div>
    @endif

    <h3 data-toc-id="bab2_b">B. Analisis per Indikator Utama</h3>
    @foreach ($rapor['main_indicators'] ?? [] as $idx => $ind)
        @if (($ind['capaian_level'] ?? '') !== 'tidak_tersedia')
            @php $kode = $ind['kode_indikator'] ?? '-'; @endphp
            <p class="text-bold" style="margin-top:10px;">{{ $idx + 1 }}. {{ $ind['nama_indikator'] }} ({{ $kode }})</p>
            <table class="data" style="font-size:8pt;">
                <thead>
                    <tr><th style="width:10%;">Kode</th><th style="width:46%;">Indikator / Subindikator</th><th style="width:14%;">Capaian</th><th style="width:13%;">Skor</th><th style="width:17%;">Perubahan</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="text-center">{{ $kode }}</td>
                        <td class="text-bold">{{ $ind['nama_indikator'] }}</td>
                        <td class="text-center">{{ $ind['capaian_label'] ?? '-' }}</td>
                        <td class="text-center">{{ $ind['skor_sekarang'] ?? '-' }}</td>
                        <td class="text-center">{{ $ind['perubahan_skor_label'] ?? '-' }}</td>
                    </tr>
                    @foreach ($subMap[$kode] ?? [] as $sub)
                        <tr>
                            <td class="text-center">{{ $sub['kode_indikator'] ?? '-' }}</td>
                            <td>{{ $sub['nama_indikator'] ?? '-' }}</td>
                            <td class="text-center">{{ $sub['capaian_label'] ?? '-' }}</td>
                            <td class="text-center">{{ $sub['skor_sekarang'] ?? '-' }}</td>
                            <td class="text-center">{{ $sub['perubahan_skor_label'] ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if (isset($analysisByKode[$kode]))
                @php $an = $analysisByKode[$kode]; @endphp
                <p><strong>Identifikasi:</strong> {{ $an['identifikasi'] }}</p>
                <p><strong>Refleksi:</strong> {{ $an['refleksi'] }}</p>
                @if (!empty($an['arah_benahi']))
                    <p style="margin-bottom:2px;"><strong>Arah benahi:</strong></p>
                    <ul>
                        @foreach ($an['arah_benahi'] as $ab)
                            <li>{{ $ab }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif
        @endif
    @endforeach
@endif

<h3 data-toc-id="bab2_c">{{ $onlyPriority ? 'A.' : 'C.' }} Penetapan Prioritas Pembenahan</h3>
<table class="data">
    <thead>
        <tr><th style="width:10%;">Urutan</th><th style="width:36%;">Prioritas</th><th style="width:54%;">Alasan Utama</th></tr>
    </thead>
    <tbody>
        @foreach ($intro['priority_table'] ?? [] as $p)
            <tr>
                <td class="text-center">{{ $p['urutan'] }}</td>
                <td>{{ $p['prioritas'] }}</td>
                <td>{{ $p['alasan_utama'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

@if ($includeIrb && !empty($rapor['irb_pairs']))
    <h3 data-toc-id="bab2_d">{{ $onlyPriority ? 'B.' : 'D.' }} Tabel Identifikasi, Refleksi, dan Benahi (IRB)</h3>
    <table class="data" style="font-size:8pt;">
        <thead>
            <tr><th style="width:5%;">No</th><th style="width:23%;">Identifikasi</th><th style="width:18%;">Akar Level 1</th><th style="width:19%;">Akar Level 2</th><th style="width:35%;">Inti Pembenahan</th></tr>
        </thead>
        <tbody>
            @foreach ($rapor['irb_pairs'] as $pair)
                <tr>
                    <td class="text-center">{{ $pair['no'] }}</td>
                    <td>{{ $pair['identifikasi_nama'] }} ({{ $pair['capaian_label'] }}; {{ $pair['skor'] }})</td>
                    <td>{{ $pair['akar_masalah_l1'] }}</td>
                    <td>{{ $pair['akar_masalah_l2'] }}</td>
                    <td>{{ \Illuminate\Support\Str::limit($pair['rkjp_kegiatan'] ?: $pair['kegiatan_benahi'], 220) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
