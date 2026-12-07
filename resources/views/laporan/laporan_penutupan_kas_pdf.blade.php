<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Penutupan Kas Bulanan</title>
    <style>
        @page {
            margin: 1.5cm 1.8cm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: {{ $printSettings['font_size'] ?? '10pt' }};
            line-height: 1.45;
            color: #000000;
        }
        .page-break {
            page-break-after: always;
        }
        .title-block {
            text-align: center;
            margin-bottom: 18px;
        }
        .title-block .title-line {
            font-weight: bold;
            font-size: 11.5pt;
            margin: 2px 0;
            text-transform: uppercase;
        }
        .title-block .sub-line {
            font-weight: bold;
            font-size: 10.5pt;
            margin: 2px 0;
        }
        .opening-paragraph {
            text-align: justify;
            margin: 0 0 18px 0;
            line-height: 1.5;
        }
        .summary-box {
            border: 2px solid #000000;
            padding: 12px 16px 14px 16px;
            margin-bottom: 24px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-table td {
            padding: 4px 4px;
            vertical-align: top;
        }
        .summary-table .section-letter {
            width: 24px;
            font-weight: bold;
        }
        .summary-table .section-title {
            font-weight: bold;
            padding-bottom: 6px;
        }
        .summary-table .section-spacer td {
            padding-top: 16px;
        }
        .summary-table .item-code {
            width: 38px;
            padding-left: 24px;
        }
        .summary-table .item-label {
            width: auto;
        }
        .summary-table .rp-col {
            width: 30px;
            text-align: left;
            padding-left: 12px;
            white-space: nowrap;
        }
        .summary-table .amount-col {
            width: 115px;
            text-align: right;
            white-space: nowrap;
        }
        .summary-table .total-row td {
            font-weight: bold;
            padding-top: 6px;
        }
        .summary-table .total-line-rp {
            border-top: 1.5px solid #000000;
        }
        .summary-table .total-line-amount {
            border-top: 1.5px solid #000000;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            page-break-inside: avoid;
        }
        .signature-table td {
            width: 50%;
            vertical-align: top;
            padding: 2px 8px;
        }
        .sig-space {
            height: 64px;
        }
        .sig-name {
            font-weight: bold;
            text-decoration: underline;
        }
        .sig-nip {
            margin-top: 2px;
        }
    </style>
</head>
<body>
    @php
        $fmtMoney = function ($val, bool $dashOnZero = false): string {
            $rounded = (int) round((float) $val);
            if ($dashOnZero && $rounded === 0) {
                return '-';
            }
            return number_format($rounded, 0, ',', '.');
        };
    @endphp

    @foreach ($reports as $index => $report)
        @php
            $nipKs = trim((string) ($report['nip_kepala_sekolah'] ?? ''));
            $nipBendahara = trim((string) ($report['nip_bendahara'] ?? ''));
            $showNipKs = $nipKs !== '' && $nipKs !== '-';
            $showNipBendahara = $nipBendahara !== '' && $nipBendahara !== '-';
            $kotaTtd = trim((string) ($report['kabupaten_kota'] ?? ''));
            if ($kotaTtd === '' || $kotaTtd === '-') {
                $kotaTtd = trim((string) ($report['kecamatan'] ?? ''));
            }
        @endphp

        <div class="{{ $index < count($reports) - 1 ? 'page-break' : '' }}">
            @include('partials.doc_kop_surat', ['docKey' => 'bku_lpkb', 'sekolah' => $report['sekolah'] ?? null])

            <div class="title-block">
                <div class="title-line">LAPORAN PENUTUPAN KAS BULANAN</div>
                <div class="sub-line">BULAN : {{ $report['bulan_upper'] }} {{ $report['tahun'] }}</div>
                <div class="sub-line">NOMOR : {{ $report['nomor_surat'] }}</div>
            </div>

            <p class="opening-paragraph">
                {{ $report['teks_pembuka'] }}
            </p>

            <div class="summary-box">
                <table class="summary-table">
                    <tr>
                        <td class="section-letter">A</td>
                        <td class="section-title" colspan="4">Kas di Bendahara {{ $report['nama_dana_bendahara'] }}</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td class="item-code">A.1</td>
                        <td class="item-label">Saldo awal bulan tanggal {{ $report['tanggal_awal_bulan'] }}</td>
                        <td class="rp-col">Rp</td>
                        <td class="amount-col">{{ $fmtMoney($report['saldo_awal'], false) }}</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td class="item-code">A.2</td>
                        <td class="item-label">Jumlah Penerimaan</td>
                        <td class="rp-col">Rp</td>
                        <td class="amount-col">{{ $fmtMoney($report['jumlah_penerimaan'], false) }}</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td class="item-code">A.3</td>
                        <td class="item-label">Jumlah Pengeluaran</td>
                        <td class="rp-col">Rp</td>
                        <td class="amount-col">{{ $fmtMoney($report['jumlah_pengeluaran'], false) }}</td>
                    </tr>
                    <tr class="total-row">
                        <td></td>
                        <td class="item-code">A.4</td>
                        <td class="item-label">Saldo Akhir bulan tanggal {{ $report['tanggal_akhir_bulan'] }}</td>
                        <td class="rp-col total-line-rp">Rp</td>
                        <td class="amount-col total-line-amount">{{ $fmtMoney($report['saldo_akhir'], false) }}</td>
                    </tr>

                    <tr class="section-spacer">
                        <td class="section-letter">B</td>
                        <td class="section-title" colspan="4">Rekapitulasi Posisi Kas di Bendahara {{ $report['nama_dana_bendahara'] }}</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td class="item-code">B.1</td>
                        <td class="item-label">Saldo di Kas Tunai</td>
                        <td class="rp-col">Rp</td>
                        <td class="amount-col">{{ $fmtMoney($report['saldo_kas_tunai'], true) }}</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td class="item-code">B.2</td>
                        <td class="item-label">Saldo di Bank</td>
                        <td class="rp-col">Rp</td>
                        <td class="amount-col">{{ $fmtMoney($report['saldo_bank'], true) }}</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td class="item-code">B.3</td>
                        <td class="item-label">Pajak yang belum di setorkan</td>
                        <td class="rp-col">Rp</td>
                        <td class="amount-col">{{ $fmtMoney($report['pajak_belum_disetor'], true) }}</td>
                    </tr>
                    <tr class="total-row">
                        <td></td>
                        <td class="item-code">B.4</td>
                        <td class="item-label">Saldo Total</td>
                        <td class="rp-col total-line-rp">Rp</td>
                        <td class="amount-col total-line-amount">{{ $fmtMoney($report['saldo_total'], false) }}</td>
                    </tr>
                </table>
            </div>

            <table class="signature-table">
                <tr>
                    <td>&nbsp;</td>
                    <td style="padding-left: 48px;">{{ $kotaTtd !== '' ? $kotaTtd.', ' : '' }}{{ $report['tanggal_penutupan'] }}</td>
                </tr>
                <tr>
                    <td>Mengetahui</td>
                    <td>&nbsp;</td>
                </tr>
                <tr>
                    <td>Kepala {{ $report['nama_sekolah'] }}</td>
                    <td style="padding-left: 48px;">Bendahara {{ $report['nama_dana_bendahara'] }}</td>
                </tr>
                <tr>
                    <td class="sig-space"></td>
                    <td class="sig-space"></td>
                </tr>
                <tr>
                    <td>
                        <div class="sig-name">{{ $report['nama_kepala_sekolah'] }}</div>
                        @if ($showNipKs)
                            <div class="sig-nip">{{ $report['jenis_nip_kepala_sekolah'] }}. {{ $nipKs }}</div>
                        @endif
                    </td>
                    <td style="padding-left: 48px;">
                        <div class="sig-name">{{ $report['nama_bendahara'] }}</div>
                        @if ($showNipBendahara)
                            <div class="sig-nip">{{ $report['jenis_nip_bendahara'] }}. {{ $nipBendahara }}</div>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    @endforeach
</body>
</html>
