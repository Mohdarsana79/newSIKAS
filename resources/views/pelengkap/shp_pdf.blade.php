<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Hasil Pemeriksaan (SHP)</title>
    <style>
        @page {
            margin: 1.5cm 2cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: {{ $fontSize ?? '11pt' }};
            line-height: 1.4;
            margin: 0;
            padding: 0;
            color: #111827;
        }

        .title {
            text-align: center;
            font-weight: bold;
            font-size: 1.18em;
            text-decoration: underline;
            margin-top: 6px;
            margin-bottom: 2px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .subtitle {
            text-align: center;
            margin-bottom: 16px;
            font-size: 0.98em;
        }

        .paragraph {
            text-align: justify;
            margin: 0 0 10px 0;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 12px 18px;
        }

        .info-table td {
            vertical-align: top;
            padding: 2.5px 0;
        }

        .info-label {
            width: 195px;
        }

        .info-sep {
            width: 14px;
            text-align: center;
        }

        .item-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 16px 0;
        }

        .item-table th,
        .item-table td {
            border: 1px solid #1f2937;
            padding: 6px 8px;
            vertical-align: middle;
        }

        .item-table thead th {
            background-color: #f1f5f9;
            font-weight: bold;
            text-align: center;
            font-size: 0.95em;
        }

        .item-table tr {
            page-break-inside: avoid;
        }

        .text-left {
            text-align: left;
        }

        .text-center {
            text-align: center;
        }

        .closing {
            margin: 10px 0 24px 0;
            text-align: justify;
        }

        .signature-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-top: 12px;
            page-break-inside: avoid;
        }

        .signature-table td {
            vertical-align: top;
            text-align: center;
        }

        .sig-col {
            width: 44%;
        }

        .sig-spacer {
            width: 12%;
        }

        .sig-space {
            height: 64px;
        }

        .sig-name {
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>

<body>
    @include('partials.doc_kop_surat', [
        'docKey' => 'pelengkap_shp',
        'sekolah' => $sekolah,
    ])

    <div class="title">SURAT HASIL PEMERIKSAAN</div>
    <div class="subtitle">Nomor : {{ $shp->nomor_shp ?: '-' }}</div>

    <p class="paragraph">
        Pada hari ini, <strong>{{ $hariShp }}</strong> tanggal <strong>{{ $tanggalTerbilang }}</strong> bulan
        <strong>{{ $bulanShp }}</strong> tahun <strong>{{ $tahunTerbilang }}</strong>, sesuai dengan :
    </p>

    <table class="info-table">
        <tr>
            <td class="info-label">Nomor Surat Pemesanan</td>
            <td class="info-sep">:</td>
            <td>{{ $shp->nomor_sp ?: '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">Tanggal</td>
            <td class="info-sep">:</td>
            <td>{{ $tanggalSpFormatted }}</td>
        </tr>
        <tr>
            <td class="info-label">Nama Pekerjaan</td>
            <td class="info-sep">:</td>
            <td>{{ $namaPekerjaan ?: '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">Alokasi Anggaran</td>
            <td class="info-sep">:</td>
            <td>{{ $alokasiAnggaran ?: '-' }}</td>
        </tr>
    </table>

    <p class="paragraph" style="margin-bottom: 4px;">Yang bertanda tangan di bawah ini :</p>

    <table class="info-table">
        <tr>
            <td class="info-label">Nama</td>
            <td class="info-sep">:</td>
            <td>{{ $shp->pemeriksa_nama ?: '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">Jabatan</td>
            <td class="info-sep">:</td>
            <td>{{ $shp->pemeriksa_jabatan ?: 'Kepala Sekolah' }}</td>
        </tr>
        <tr>
            <td class="info-label">Nama Satuan Pendidikan</td>
            <td class="info-sep">:</td>
            <td>{{ $shp->nama_satuan_pendidikan ?: ($sekolah?->nama_sekolah ?? '-') }}</td>
        </tr>
        <tr>
            <td class="info-label">Alamat</td>
            <td class="info-sep">:</td>
            <td>{{ $shp->pemeriksa_alamat ?: ($sekolah?->alamat ?? '-') }}</td>
        </tr>
        @if (! empty($shp->pemeriksa_telepon))
            <tr>
                <td class="info-label">No. Telepon</td>
                <td class="info-sep">:</td>
                <td>{{ $shp->pemeriksa_telepon }}</td>
            </tr>
        @endif
    </table>

    <p class="paragraph" style="margin-top: 8px; margin-bottom: 6px;">
        Telah melakukan pemeriksaan terhadap hasil pekerjaan sesuai Surat Pemesanan dimaksud dengan rincian sebagai berikut :
    </p>

    <table class="item-table">
        <thead>
            <tr>
                <th style="width: 6%;">No.</th>
                <th style="width: 44%;">Nama Barang / Jasa</th>
                <th style="width: 16%;">Jumlah</th>
                <th style="width: 17%;">Spesifikasi</th>
                <th style="width: 17%;">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $index => $item)
                @php
                    $qtyVal = (float) ($item['jumlah'] ?? 0);
                    $qtyText = floor($qtyVal) == $qtyVal
                        ? number_format($qtyVal, 0, ',', '.')
                        : rtrim(rtrim(number_format($qtyVal, 2, ',', '.'), '0'), ',');
                    $satuanText = trim((string) ($item['satuan'] ?? ''));
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-left">{{ $item['nama'] ?? '-' }}</td>
                    <td class="text-center">{{ $qtyText }}{{ $satuanText !== '' ? ' '.$satuanText : '' }}</td>
                    <td class="text-center">{{ $item['spesifikasi'] ?? 'Sesuai' }}</td>
                    <td class="text-center">{{ $item['kondisi'] ?? 'Baik' }}</td>
                </tr>
            @empty
                <tr>
                    <td class="text-center">1</td>
                    <td class="text-left">{{ $namaPekerjaan ?: '-' }}</td>
                    <td class="text-center">1 Paket</td>
                    <td class="text-center">Sesuai</td>
                    <td class="text-center">Baik</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="closing">
        Demikian Surat Hasil Pemeriksaan ini dibuat dengan sebenar-benarnya untuk dapat dipergunakan sebagaimana mestinya.
    </p>

    <table class="signature-table">
        <tr>
            <td class="sig-col">
                <div><strong>PIHAK PERTAMA</strong></div>
                @if (! empty($shp->pihak_pertama_instansi))
                    <div>{{ $shp->pihak_pertama_instansi }}</div>
                @else
                    <div>&nbsp;</div>
                @endif
                <div class="sig-space"></div>
                <div class="sig-name">{{ $shp->pihak_pertama_nama ?: '................................' }}</div>
                @if (! empty($shp->pihak_pertama_jabatan))
                    <div>{{ $shp->pihak_pertama_jabatan }}</div>
                @endif
            </td>
            <td class="sig-spacer"></td>
            <td class="sig-col">
                <div><strong>PIHAK KEDUA</strong></div>
                <div>{{ $shp->pemeriksa_jabatan ?: 'Kepala Sekolah' }}</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $shp->pemeriksa_nama ?: '................................' }}</div>
                @if (! empty($shp->pemeriksa_nip))
                    <div>{{ $labelIdPemeriksa ?? 'NIP' }}. {{ $shp->pemeriksa_nip }}</div>
                @endif
            </td>
        </tr>
    </table>
</body>

</html>
