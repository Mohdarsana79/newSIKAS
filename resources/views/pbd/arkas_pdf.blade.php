<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Lembar Kerja Rancangan ARKAS {{ $plan->tahun_perencanaan }}</title>
    <style>
        @page {
            size: F4 landscape;
            margin: 1.1cm 1.2cm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 9pt;
            line-height: 1.3;
            color: #111827;
        }
        .header {
            text-align: center;
            font-weight: bold;
            margin-bottom: 12px;
            text-transform: uppercase;
            font-size: 11pt;
        }
        .header small {
            display: block;
            margin-top: 3px;
            font-size: 8.8pt;
            font-weight: normal;
            color: #374151;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 2px 4px;
            vertical-align: top;
        }
        .meta-label {
            width: 180px;
            font-weight: bold;
        }
        .border-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 8.5pt;
        }
        .border-table th, .border-table td {
            border: 1px solid #1f2937;
            padding: 4px 5px;
            vertical-align: top;
        }
        .border-table th {
            text-align: center;
            background-color: #eef2f7;
            font-weight: bold;
            vertical-align: middle;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .bold { font-weight: bold; }
        .total-row td {
            background-color: #f3f4f6;
            font-weight: bold;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
        }
        .signature-space {
            height: 62px;
        }
    </style>
</head>
<body>
    @include('partials.doc_kop_surat', ['docKey' => 'rkas_lembar_kerja_221', 'sekolah' => $sekolah ?? null])

    <div class="header">
        LEMBAR KERJA RANCANGAN ARKAS TAHUN ANGGARAN {{ $plan->tahun_perencanaan }}
        <small>
            Rujukan Penganggaran Berdasarkan Rapor Pendidikan Tahun {{ $plan->tahun_rapor }}
            · {{ ($uraianMode ?? 'arkas') === 'sikas' ? 'Versi Uraian SIKAS' : 'Versi Uraian ARKAS (SSH & No. Rekening)' }}
        </small>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Nama Satuan Pendidikan</td>
            <td width="12">:</td>
            <td>{{ $plan->nama_satuan ?: ($sekolah->nama_sekolah ?? '-') }}</td>
            <td class="meta-label">Sumber Dana Acuan</td>
            <td width="12">:</td>
            <td>{{ $plan->sumber_dana_acuan }}</td>
        </tr>
        <tr>
            <td class="meta-label">NPSN</td>
            <td>:</td>
            <td>{{ $plan->npsn ?: ($sekolah->npsn ?? '-') }}</td>
            <td class="meta-label">Target Estimasi Pagu</td>
            <td>:</td>
            <td>{{ $plan->target_pagu_anggaran > 0 ? 'Rp '.number_format($plan->target_pagu_anggaran, 0, ',', '.') : '-' }}</td>
        </tr>
    </table>

    <table class="border-table">
        <thead>
            <tr>
                <th width="3%">No</th>
                <th width="14%">Kegiatan Benahi</th>
                <th width="15%">Penjelasan Implementasi Kegiatan</th>
                <th width="15%">Kegiatan ARKAS</th>
                <th width="17%">{{ ($uraianMode ?? 'arkas') === 'sikas' ? 'Uraian Kegiatan (SIKAS)' : 'Uraian Kegiatan ARKAS (SSH)' }}</th>
                <th width="9%">Bulan Dianggarkan</th>
                <th width="5%">Jumlah</th>
                <th width="6%">Satuan</th>
                <th width="8%">Harga Satuan</th>
                <th width="8%">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $item->kegiatan_benahi }}</td>
                    <td>{{ $item->penjelasan_implementasi }}</td>
                    <td>
                        {{ $item->kegiatan_arkas }}
                        @if($item->kode_kegiatan_ref)
                            <br><span style="color: #4b5563; font-size: 7.5pt;">(Kode: {{ $item->kode_kegiatan_ref }})</span>
                        @endif
                    </td>
                    <td>
                        {{ ($uraianMode ?? 'arkas') === 'sikas' ? $item->formattedUraianSikas() : $item->formattedUraianArkas() }}
                    </td>
                    <td class="text-center">{{ $item->bulan_dianggarkan }}</td>
                    <td class="text-right">{{ rtrim(rtrim(number_format($item->jumlah, 2, ',', '.'), '0'), ',') }}</td>
                    <td class="text-center">{{ $item->satuan }}</td>
                    <td class="text-right">{{ number_format($item->harga_satuan, 0, ',', '.') }}</td>
                    <td class="text-right bold">{{ number_format($item->total, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center" style="padding: 16px; color: #6b7280;">
                        Belum ada rincian item pada Lembar Kerja Rancangan ARKAS.
                    </td>
                </tr>
            @endforelse
            @if($items->count() > 0)
                <tr class="total-row">
                    <td colspan="9" class="text-right">TOTAL RANCANGAN ANGGARAN ARKAS</td>
                    <td class="text-right">Rp {{ number_format($grandTotal, 0, ',', '.') }}</td>
                </tr>
            @endif
        </tbody>
    </table>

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
