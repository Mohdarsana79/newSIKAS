@php
    $babLabel = $babLabel ?? 'BAB V';
    $includeAktualisasi = $includeAktualisasi ?? true;
@endphp
<div class="page-break"></div>
<div class="chapter-heading" data-toc-id="bab5">{{ $babLabel }}<br>{{ $includeAktualisasi ? 'RENCANA MONITORING, EVALUASI, DAN AKTUALISASI' : 'RENCANA MONITORING, EVALUASI, DAN MANAJEMEN RISIKO' }}</div>

<h3 data-toc-id="bab5_a">A. Tujuan dan Mekanisme</h3>
<p class="indent">{{ $monev['monev_tujuan'] ?? '' }}</p>
<ol>
    @foreach ($monev['monev_mekanisme'] ?? [] as $mk)
        <li>{{ $mk }}</li>
    @endforeach
</ol>

<h3 data-toc-id="bab5_b">B. Susunan Tim Monitoring dan Evaluasi</h3>
<table class="data">
    <thead>
        <tr><th style="width:25%;">Peran</th><th style="width:37%;">Nama</th><th style="width:38%;">Tugas</th></tr>
    </thead>
    <tbody>
        @foreach ($monev['tim_monev'] ?? [] as $tm)
            <tr>
                <td class="text-bold">{{ $tm['peran'] }}</td>
                <td>{{ $tm['nama'] }}</td>
                <td>{{ $tm['tugas'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h3 data-toc-id="bab5_c">C. Jadwal Monitoring dan Evaluasi</h3>
<table class="data">
    <thead>
        <tr><th style="width:24%;">Waktu</th><th style="width:44%;">Agenda</th><th style="width:32%;">Keluaran</th></tr>
    </thead>
    <tbody>
        @foreach ($monev['jadwal_monev'] ?? [] as $jm)
            <tr>
                <td>{{ $jm['waktu'] }}</td>
                <td>{{ $jm['agenda'] }}</td>
                <td>{{ $jm['keluaran'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h3 data-toc-id="bab5_d">D. Manajemen Risiko</h3>
<table class="data">
    <thead>
        <tr><th style="width:24%;">Risiko</th><th style="width:22%;">Dampak</th><th style="width:36%;">Mitigasi</th><th style="width:18%;">Pemilik</th></tr>
    </thead>
    <tbody>
        @foreach ($monev['manajemen_risiko'] ?? [] as $mr)
            <tr>
                <td>{{ $mr['risiko'] }}</td>
                <td>{{ $mr['dampak'] }}</td>
                <td>{{ $mr['mitigasi'] }}</td>
                <td>{{ $mr['pemilik'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

@if ($includeAktualisasi && !empty($rkt['programs']))
    <div class="page-break"></div>
    <h3 data-toc-id="bab5_e">E. Format Aktualisasi dan Dokumentasi Pelaksanaan</h3>
    @foreach ($rkt['programs'] as $prog)
        <div style="page-break-inside:avoid;margin-bottom:12px;">
            <p class="text-bold" style="margin-bottom:3px;">Lembar Aktualisasi {{ $prog['kode'] }}: {{ $prog['nama_program'] }}</p>
            <table class="data" style="font-size:8pt;">
                <thead><tr><th style="width:32%;">Uraian</th><th style="width:68%;">Catatan Pelaksanaan</th></tr></thead>
                <tbody>
                    @foreach (['Tanggal dan tempat', 'Jumlah peserta', 'Ringkasan pelaksanaan', 'Capaian terhadap indikator', 'Realisasi anggaran (Rp)', 'Kendala dan tindak lanjut', 'Dokumentasi (tempel foto)', 'Paraf penanggung jawab'] as $lbl)
                        <tr><td>{{ $lbl }}</td><td style="height:18px;">&nbsp;</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
@endif
