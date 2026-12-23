@php
    $peng = $paired['penganggaran'];
    $pengesahan = $paired['pengesahan'] ?? [];
    $tempat = $pengesahan['tempat'] ?? ($plan->tempat_pengesahan ?: $school['kecamatan_clean']);
    $tanggalFormatted = $pengesahan['tanggal_formatted'] ?? null;
    $docDesc = match ($docType) {
        'rkjm' => "Rencana Kerja Jangka Menengah (RKJM) Tahun {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}",
        'rkts' => "Rencana Kerja Tahunan Sekolah (RKTS/RKT) dan Rancangan RKAS Tahun Anggaran {$plan->tahun_perencanaan}",
        default => "Laporan Perencanaan Berbasis Data (PBD) sebagai dasar penyusunan RKJM {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}, RKTS/RKT {$plan->tahun_perencanaan}, dan Rancangan RKAS Tahun Anggaran {$plan->tahun_perencanaan}",
    };
@endphp
<div class="page-break"></div>
@if (!empty($useKopSurat) && !empty($sekolah))
    @include('partials.doc_kop_surat', ['sekolah' => $sekolah, 'docKey' => 'pbd_report', 'forceShow' => true])
@endif
<div class="chapter-heading" data-toc-id="pengesahan">LEMBAR PENGESAHAN</div>
<p class="indent">Dokumen {{ $docDesc }} pada:</p>
<table class="plain" style="margin-left:16px;font-size:10pt;">
    <tr><td style="width:185px;">Nama Satuan Pendidikan</td><td style="width:12px;">:</td><td><strong>{{ $school['nama_sekolah'] }}</strong></td></tr>
    <tr><td>NPSN</td><td>:</td><td>{{ $school['npsn'] }}</td></tr>
    <tr><td>Status</td><td>:</td><td>{{ $school['status'] }}</td></tr>
    <tr><td>Alamat</td><td>:</td><td>{{ $school['alamat_lengkap'] }}</td></tr>
    <tr><td>Tahun Anggaran</td><td>:</td><td>{{ $plan->tahun_perencanaan }}</td></tr>
</table>
<p style="text-align:center;margin-top:20px;">Ditetapkan di {{ $tempat }} pada tanggal {{ $tanggalFormatted ?: '.......................... 20....' }}</p>

<table class="sig-table">
    <tr>
        <td>
            Menyetujui,<br>{{ $peng['komite_jabatan'] ?: 'Ketua Komite Sekolah' }}
            <div class="sig-space"></div>
            <span class="sig-name">{{ $peng['komite'] ?: '(........................................)' }}</span>
        </td>
        <td>
            Kepala Sekolah,
            <div class="sig-space"></div>
            <span class="sig-name">{{ $peng['kepala_sekolah'] ?: '(........................................)' }}</span>
            @if (!empty($peng['nip_kepala_sekolah']))
                <br>{{ $peng['jenis_nip_kepala_sekolah'] }} {{ $peng['nip_kepala_sekolah'] }}
            @endif
        </td>
    </tr>
    <tr>
        <td style="padding-top:24px;">
            Mengetahui,<br>Pengawas Sekolah
            <div class="sig-space"></div>
            <span class="sig-name">{{ $report->pengawas_nama ?: '(........................................)' }}</span><br>
            NIP {{ $report->pengawas_nip ?: '..............................' }}
        </td>
        <td style="padding-top:24px;">
            Mengesahkan,<br>Kepala {{ $report->nama_dinas_kabupaten ?: 'Dinas Pendidikan dan Kebudayaan' }}<br>{{ $school['kabupaten_kota'] }}
            <div class="sig-space" style="height:36px;"></div>
            <span class="sig-name">{{ $report->kadis_nama ?: '(........................................)' }}</span><br>
            NIP {{ $report->kadis_nip ?: '..............................' }}
        </td>
    </tr>
</table>
