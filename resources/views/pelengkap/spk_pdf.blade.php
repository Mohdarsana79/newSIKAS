<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Perintah Kerja (SPK)</title>
    <style>
        @page {
            margin: 1.3cm 1.6cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: {{ $fontSize ?? '10.5pt' }};
            line-height: 1.35;
            margin: 0;
            padding: 0;
            color: #111827;
        }

        .spk-box-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 6px;
        }

        .spk-box-table td,
        .spk-box-table th {
            border: 1.2px solid #000000;
            padding: 5px 8px;
            vertical-align: top;
        }

        .inner-meta-table {
            width: 100%;
            border-collapse: collapse;
        }

        .inner-meta-table td {
            border: none !important;
            padding: 1.5px 0 !important;
            vertical-align: top;
        }

        .spk-title-cell {
            width: 45%;
            text-align: center;
            vertical-align: middle !important;
            font-weight: bold;
            font-size: 1.05em;
        }

        .spk-school-cell {
            width: 55%;
            font-weight: bold;
        }

        .spk-paket-cell {
            padding: 6px 10px 10px 10px !important;
        }

        .spk-paket-label {
            font-weight: bold;
            margin-bottom: 10px;
        }

        .spk-paket-program {
            text-align: center;
            font-weight: bold;
            margin-bottom: 14px;
        }

        .spk-paket-uraian {
            text-align: center;
            font-weight: bold;
            margin-bottom: 4px;
        }

        .spk-berlaku-cell {
            text-align: center;
            vertical-align: middle !important;
            font-weight: bold;
            padding: 10px 12px !important;
        }

        .spk-rincian-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        .spk-rincian-table th,
        .spk-rincian-table td {
            border: 1.2px solid #000000;
            padding: 4px 6px;
            vertical-align: middle;
        }

        .spk-rincian-table th {
            font-weight: bold;
            text-align: center;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .text-left {
            text-align: left;
        }

        .font-bold {
            font-weight: bold;
        }

        .instruksi-block {
            margin-top: 12px;
            margin-bottom: 14px;
            text-align: justify;
        }

        .instruksi-title {
            margin-bottom: 3px;
        }

        .signature-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-top: 14px;
            page-break-inside: avoid;
        }

        .signature-table td {
            vertical-align: top;
        }

        .signature-col-left {
            width: 38%;
            padding-right: 12px;
        }

        .signature-col-spacer {
            width: 28%;
        }

        .signature-col-right {
            width: 34%;
        }

        .sig-space {
            height: 60px;
        }

        .sig-name {
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>

<body>
    @php
        $namaSekolah = $sekolah?->nama_sekolah ?: 'Sekolah';
        $satuanPendidikan = $spk->nama_satuan_pendidikan ?: $namaSekolah;
        $summaryRows = 2 + ($tampilkanPajak ? 3 : 0);
    @endphp

    @include('partials.doc_kop_surat', [
        'docKey' => 'pelengkap_spk',
        'sekolah' => $sekolah,
    ])

    {{-- Tabel Header & Informasi Paket SPK --}}
    <table class="spk-box-table">
        <tr>
            <td class="spk-title-cell" rowspan="2">
                SURAT PERINTAH KERJA ( SPK )
            </td>
            <td class="spk-school-cell">
                Nama Satuan Pendidikan : {{ $satuanPendidikan }}
            </td>
        </tr>
        <tr>
            <td>
                <table class="inner-meta-table">
                    <tr>
                        <td style="width: 90px; font-weight: bold;">Nomor SPK</td>
                        <td style="width: 14px; text-align: center; font-weight: bold;">:</td>
                        <td>{{ $spk->nomor_spk ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Tanggal</td>
                        <td style="text-align: center; font-weight: bold;">:</td>
                        <td>{{ $tanggalSpkFormatted }}</td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="spk-paket-cell">
                <div class="spk-paket-label">NAMA PAKET &nbsp; :</div>
                <div class="spk-paket-program">{{ $spk->nama_paket ?: '-' }}</div>
                <div class="spk-paket-uraian">{{ $spk->uraian_paket ?: '-' }}</div>
            </td>
            <td class="spk-berlaku-cell">
                {{ $spk->keterangan_berlaku ?: $defaultKeteranganBerlaku }}
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="font-bold">SUMBER DANA &nbsp;&nbsp; : &nbsp;</span>{{ $spk->sumber_dana ?: '-' }}
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <table class="inner-meta-table">
                    <tr>
                        <td style="width: 225px;">Waktu Pelaksana Kegiatan</td>
                        <td style="width: 14px; text-align: center;">:</td>
                        <td>{{ $waktuPelaksanaFormatted }}</td>
                    </tr>
                    <tr>
                        <td>Waktu Penyelesaian Kegiatan</td>
                        <td style="text-align: center;">:</td>
                        <td>{{ $waktuPenyelesaianFormatted }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Tabel Rincian Pekerjaan & Pajak --}}
    <table class="spk-rincian-table">
        <thead>
            <tr>
                <th colspan="7" style="padding: 5px 6px;">RINCIAN PEKERJAAN</th>
            </tr>
            <tr>
                <th style="width: 26px;">No</th>
                <th>Uraian Barang / Jasa</th>
                <th style="width: 19%;">Spesifikasi</th>
                <th style="width: 44px;">QTY</th>
                <th style="width: 58px;">Satuan</th>
                <th style="width: 86px;">Harga Satuan</th>
                <th style="width: 92px;">Sub Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rincianItems as $idx => $item)
                @php
                    $qtyVal = (float) ($item['qty'] ?? 0);
                    $qtyFormatted = floor($qtyVal) === $qtyVal
                        ? number_format($qtyVal, 0, ',', '.')
                        : rtrim(rtrim(number_format($qtyVal, 2, ',', '.'), '0'), ',');
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="text-left">{{ $item['uraian'] ?: '-' }}</td>
                    <td class="text-left">{{ ($item['spesifikasi'] ?? '') !== '' ? $item['spesifikasi'] : '-' }}</td>
                    <td class="text-right">{{ $qtyFormatted }}</td>
                    <td class="text-center">{{ $item['satuan'] ?: '-' }}</td>
                    <td class="text-right">Rp{{ number_format((float) ($item['harga_satuan'] ?? 0), 2, ',', '.') }}</td>
                    <td class="text-right">Rp{{ number_format((float) ($item['subtotal'] ?? 0), 2, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td class="text-center">1</td>
                    <td class="text-left">{{ $spk->uraian_paket ?: '-' }}</td>
                    <td class="text-left">-</td>
                    <td class="text-right">1</td>
                    <td class="text-center">Paket</td>
                    <td class="text-right">Rp{{ number_format($subTotal, 2, ',', '.') }}</td>
                    <td class="text-right">Rp{{ number_format($subTotal, 2, ',', '.') }}</td>
                </tr>
            @endforelse

            <tr>
                <td colspan="5" rowspan="{{ $summaryRows }}"></td>
                <td class="text-center font-bold">SUB TOTAL</td>
                <td class="text-right font-bold">Rp{{ number_format($subTotal, 0, ',', '.') }}</td>
            </tr>

            @if ($tampilkanPajak)
                <tr>
                    <td class="text-center">DPP Nilai Lain</td>
                    <td class="text-right">Rp{{ number_format($dppNilaiLain, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="text-center font-bold">PPN12%</td>
                    <td class="text-right">Rp{{ number_format($ppn12, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="text-center">DPP PPH</td>
                    <td class="text-right">Rp{{ number_format($dppPph, 0, ',', '.') }}</td>
                </tr>
            @endif

            <tr>
                <td class="text-center font-bold">Total Harga</td>
                <td class="text-right font-bold">Rp{{ number_format($totalHarga, 0, ',', '.') }}</td>
            </tr>

            <tr>
                <td colspan="7" class="font-bold" style="padding: 5px 8px;">
                    Terbilang &nbsp;&nbsp; : &nbsp;&nbsp;&nbsp; <em>( {{ $terbilangText }} )</em>
                </td>
            </tr>
        </tbody>
    </table>

    {{-- Instruksi Kepada Penyedia --}}
    <div class="instruksi-block">
        <div class="instruksi-title">INSTRUKSI KEPADA PENYEDIA :</div>
        <div>{{ $spk->instruksi_penyedia ?: $defaultInstruksiPenyedia }}</div>
    </div>

    {{-- Tanda Tangan 2 Kolom --}}
    <table class="signature-table">
        <tr>
            <td class="signature-col-left">
                <div>Untuk dan atas nama</div>
                <div>{{ $spk->pihak_pertama_instansi ?: $namaSekolah }}</div>
                <div>Selaku Kuasa Pengguna Anggaran</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $spk->pihak_pertama_nama ?: '-' }}</div>
                <div>{{ $spk->pihak_pertama_jabatan ?: 'Kepala Sekolah' }}</div>
            </td>
            <td class="signature-col-spacer"></td>
            <td class="signature-col-right">
                <div>Untuk dan atas nama</div>
                <div>{{ $spk->pihak_kedua_instansi ?: '-' }}</div>
                <div>Selaku Penyedia,</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $spk->pihak_kedua_nama ?: '-' }}</div>
                @if (! empty($spk->pihak_kedua_jabatan))
                    <div>{{ $spk->pihak_kedua_jabatan }}</div>
                @endif
            </td>
        </tr>
    </table>
</body>

</html>
