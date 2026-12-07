<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Lembar Kerja RKJP {{ $plan->tahun_perencanaan }}</title>
    <style>
        @page {
            size: F4 landscape;
            margin: 1.2cm 1.4cm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 9.5pt;
            line-height: 1.35;
            color: #111827;
        }
        .header {
            text-align: center;
            font-weight: bold;
            margin-bottom: 14px;
            text-transform: uppercase;
            font-size: 11pt;
        }
        .header small {
            display: block;
            margin-top: 3px;
            font-size: 9pt;
            font-weight: normal;
            color: #374151;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 12px;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 2px 4px;
            vertical-align: top;
        }
        .meta-label {
            width: 170px;
            font-weight: bold;
        }
        .border-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 9pt;
        }
        .border-table th, .border-table td {
            border: 1px solid #1f2937;
            padding: 5px 6px;
            vertical-align: top;
        }
        .border-table th {
            text-align: center;
            background-color: #eef2f7;
            font-weight: bold;
            vertical-align: middle;
        }
        .text-center { text-align: center; }
        .badge-ya {
            font-weight: bold;
            color: #065f46;
        }
        .badge-tidak {
            color: #4b5563;
        }
        .closing-statement {
            margin-top: 10px;
            margin-bottom: 16px;
            text-align: justify;
            font-size: 9pt;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            page-break-inside: avoid;
        }
        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
        }
        .signature-space {
            height: 64px;
        }
    </style>
</head>
<body>
    @include('partials.doc_kop_surat', ['docKey' => 'rkas_lembar_kerja_221', 'sekolah' => $sekolah ?? null])

    <div class="header">
        LEMBAR RENCANA KERJA JANGKA PENDEK (RKJP) TAHUN {{ $plan->tahun_perencanaan }}
        <small>Perencanaan Berbasis Data (PBD) Berdasarkan Rapor Pendidikan Tahun {{ $plan->tahun_rapor }}</small>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Nama Satuan Pendidikan</td>
            <td width="12">:</td>
            <td>{{ $plan->nama_satuan ?: ($sekolah->nama_sekolah ?? '-') }}</td>
        </tr>
        <tr>
            <td class="meta-label">NPSN</td>
            <td>:</td>
            <td>{{ $plan->npsn ?: ($sekolah->npsn ?? '-') }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tahun Perencanaan / RKT</td>
            <td>:</td>
            <td>{{ $plan->tahun_perencanaan }} (Dasar Rapor Pendidikan Tahun {{ $plan->tahun_rapor }})</td>
        </tr>
    </table>

    <table class="border-table">
        <thead>
            <tr>
                <th width="4%">No</th>
                <th width="16%">Identifikasi</th>
                <th width="18%">Akar Masalah</th>
                <th width="24%">Kegiatan Benahi</th>
                <th width="29%">Penjelasan Implementasi Kegiatan</th>
                <th width="9%">Membutuhkan Biaya?</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $item->identifikasi }}</td>
                    <td>{{ $item->akar_masalah }}</td>
                    <td>{{ $item->kegiatan_benahi }}</td>
                    <td>{{ $item->penjelasan_implementasi }}</td>
                    <td class="text-center">
                        <span class="{{ $item->butuh_biaya ? 'badge-ya' : 'badge-tidak' }}">
                            {{ $item->butuh_biaya ? 'Ya' : 'Tidak' }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding: 16px; color: #6b7280;">
                        Belum ada rincian kegiatan pada Lembar Kerja RKJP.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="closing-statement">
        Dokumen Rencana Kerja Jangka Pendek (RKJP) ini telah disusun berdasarkan tahapan Perencanaan Berbasis Data (PBD) dengan menggunakan data Rapor Pendidikan Tahun {{ $plan->tahun_rapor }} dan data dari sumber lain yang relevan. Proses penyusunan RKJP ini telah dilakukan secara kolaboratif bersama komite sekolah, warga sekolah, dan pihak lain yang relevan untuk memperbaiki kualitas layanan pendidikan.
    </div>

    @php
        $tanggalFormatted = $plan->tanggal_pengesahan
            ? \Carbon\Carbon::parse($plan->tanggal_pengesahan)->locale('id')->isoFormat('D MMMM YYYY')
            : \Carbon\Carbon::now()->locale('id')->isoFormat('D MMMM YYYY');
        $tempat = $plan->tempat_pengesahan ?: ($sekolah->kecamatan ?? $sekolah->kabupaten_kota ?? 'Tempat');
    @endphp

    <table class="signature-table">
        <tr>
            <td>
                &nbsp;<br>
                Mengetahui,<br>
                {{ $plan->mengetahui_jabatan ?: 'Ketua Komite Sekolah' }}
                <div class="signature-space"></div>
                <strong style="text-decoration: underline;">{{ $plan->mengetahui_nama ?: '........................................' }}</strong>
            </td>
            <td>
                {{ $tempat }}, {{ $tanggalFormatted }}<br>
                Mengesahkan,<br>
                Kepala {{ $plan->nama_satuan ?: ($sekolah->nama_sekolah ?? 'Satuan Pendidikan') }}
                <div class="signature-space"></div>
                <strong style="text-decoration: underline;">{{ $plan->mengesahkan_nama ?: ($sekolah->nama_kepala_sekolah ?? '........................................') }}</strong><br>
                {{ $plan->mengesahkan_jenis_nip ?: 'NIP' }}. {{ $plan->mengesahkan_nip ?: ($sekolah->nip_kepala_sekolah ?? '........................') }}
            </td>
        </tr>
    </table>
</body>
</html>
