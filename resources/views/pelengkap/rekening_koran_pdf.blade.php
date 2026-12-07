<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekening Koran</title>
    <style>
        @page {
            margin: 1.1cm 1.2cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: {{ $fontSize ?? '8.5pt' }};
            line-height: 1.28;
            margin: 0;
            padding: 0;
            color: #111827;
        }

        .top-header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .top-header-table td {
            vertical-align: top;
        }

        .bank-wrap {
            display: table;
        }

        .bank-logo-cell {
            display: table-cell;
            vertical-align: top;
            padding-right: 10px;
        }

        .bank-logo-cell img {
            max-width: 72px;
            max-height: 44px;
            width: auto;
            height: auto;
        }

        .bank-text-cell {
            display: table-cell;
            vertical-align: top;
            font-weight: bold;
            font-size: 1.05em;
            line-height: 1.3;
        }

        .nasabah-block {
            font-weight: bold;
            font-size: 1em;
            line-height: 1.45;
        }

        .info-table {
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .info-table td {
            padding: 1.5px 0;
            vertical-align: top;
        }

        .info-label {
            width: 115px;
        }

        .info-sep {
            width: 14px;
            text-align: center;
        }

        .rk-title {
            text-align: center;
            font-weight: bold;
            font-size: 1.12em;
            letter-spacing: 0.4px;
            margin: 6px 0 4px 0;
        }

        .rk-hal-row {
            text-align: right;
            font-weight: bold;
            margin-bottom: 3px;
            padding-right: 45px;
        }

        .ledger-table {
            width: 100%;
            border-collapse: collapse;
        }

        .ledger-table thead th {
            border-top: 1.2px solid #000000;
            border-bottom: 1.2px solid #000000;
            padding: 4px 3px;
            font-weight: bold;
            font-size: 0.94em;
            text-align: left;
            vertical-align: middle;
        }

        .ledger-table tbody td {
            padding: 2.5px 3px;
            vertical-align: top;
            font-size: 0.92em;
        }

        .ledger-table tbody tr.saldo-awal-row td {
            padding-top: 4px;
            padding-bottom: 4px;
            font-weight: bold;
        }

        .ledger-table tbody tr.last-row td {
            border-bottom: 1.2px solid #000000;
            padding-bottom: 5px;
        }

        .num {
            text-align: right !important;
            white-space: nowrap;
        }

        .center {
            text-align: center !important;
        }

        .summary-wrap {
            width: 100%;
            margin-top: 6px;
            page-break-inside: avoid;
        }

        .summary-table {
            width: 44%;
            margin-left: auto;
            border-collapse: collapse;
        }

        .summary-table td {
            padding: 2px 4px;
            font-size: 0.98em;
        }

        .sig-wrap {
            width: 100%;
            margin-top: 26px;
            page-break-inside: avoid;
        }

        .sig-box {
            width: 34%;
            margin-left: auto;
            text-align: center;
        }

        .sig-space {
            height: 54px;
        }
    </style>
</head>

<body>
    {{-- Header Bank (Kiri) & Identitas Nasabah (Kanan) --}}
    <table class="top-header-table">
        <tr>
            <td style="width: 56%;">
                <div class="bank-wrap">
                    @if (! empty($logoDataUri))
                        <div class="bank-logo-cell">
                            <img src="{{ $logoDataUri }}" alt="Logo Bank">
                        </div>
                    @endif
                    <div class="bank-text-cell">
                        <div>{{ strtoupper((string) ($rk->nama_bank ?: 'BANK')) }}</div>
                        @if (! empty($rk->kantor_cabang))
                            <div>{{ strtoupper((string) $rk->kantor_cabang) }}</div>
                        @endif
                        @if (! empty($rk->alamat_bank))
                            <div>{!! nl2br(e(strtoupper((string) $rk->alamat_bank))) !!}</div>
                        @endif
                    </div>
                </div>
            </td>
            <td style="width: 44%;">
                <div class="nasabah-block">
                    <div>{{ $rk->nama_nasabah ?: ($rk->sekolah?->nama_sekolah ?? '-') }}</div>
                    @if (! empty($rk->alamat_nasabah))
                        <div style="margin-top: 6px;">{!! nl2br(e($rk->alamat_nasabah)) !!}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    {{-- Informasi Rekening & Periode --}}
    <table class="info-table">
        <tr>
            <td class="info-label">NO. REKENING</td>
            <td class="info-sep">:</td>
            <td>{{ $rk->nomor_rekening ?: '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">MATA UANG</td>
            <td class="info-sep">:</td>
            <td>{{ $rk->mata_uang ?: 'IDR - INDONESIAN RUPIAH' }}</td>
        </tr>
        <tr>
            <td class="info-label">NPWP</td>
            <td class="info-sep">:</td>
            <td>{{ $rk->npwp ?: '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">PERIODE</td>
            <td class="info-sep">:</td>
            <td>{{ $periodeLabel }}</td>
        </tr>
    </table>

    <div class="rk-title">REKENING KORAN</div>

    {{-- Tabel Mutasi Rekening Koran --}}
    <table class="ledger-table">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 64px;">Tgl Transaksi</th>
                <th style="width: 78px;">No. Arsip</th>
                <th style="width: 30px;" class="center">Kode</th>
                <th>Keterangan</th>
                <th style="width: 74px;" class="num">Mutasi Debet</th>
                <th style="width: 74px;" class="num">Mutasi Kredit</th>
                <th style="width: 78px;" class="num">Saldo</th>
                <th style="width: 22px;" class="center">D/K</th>
                <th style="width: 42px;">UserId</th>
                <th style="width: 38px;" class="center">Cab Lok</th>
            </tr>
        </thead>
        <tbody>
            <tr class="saldo-awal-row {{ count($items) === 0 ? 'last-row' : '' }}">
                <td colspan="7">SALDO AWAL</td>
                <td class="num">{{ number_format((float) $rk->saldo_awal, 2, '.', ',') }}</td>
                <td class="center">{{ (float) $rk->saldo_awal < 0 ? 'D' : '' }}</td>
                <td colspan="2"></td>
            </tr>

            @foreach ($items as $idx => $item)
                @php
                    $isLast = $idx === count($items) - 1;
                    $debetVal = (float) ($item['mutasi_debet'] ?? 0);
                    $kreditVal = (float) ($item['mutasi_kredit'] ?? 0);
                    $saldoVal = (float) ($item['saldo'] ?? 0);
                @endphp
                <tr class="{{ $isLast ? 'last-row' : '' }}">
                    <td>{{ $idx + 1 }}</td>
                    <td style="white-space: nowrap;">{{ ($item['tanggal_transaksi'] ?? '') !== '' ? $item['tanggal_transaksi'] : '-' }}</td>
                    <td style="word-break: break-all;">{{ $item['no_arsip'] ?? '' }}</td>
                    <td class="center">{{ $item['kode'] ?? '' }}</td>
                    <td>{!! nl2br(e((string) ($item['keterangan'] ?? ''))) !!}</td>
                    <td class="num">{{ $debetVal > 0 ? number_format($debetVal, 2, '.', ',') : '' }}</td>
                    <td class="num">{{ $kreditVal > 0 ? number_format($kreditVal, 2, '.', ',') : '' }}</td>
                    <td class="num">{{ number_format(abs($saldoVal), 2, '.', ',') }}</td>
                    <td class="center">{{ ($item['dk'] ?? '') !== '' ? $item['dk'] : ($saldoVal >= 0 ? 'K' : 'D') }}</td>
                    <td>{{ $item['user_id'] ?? '' }}</td>
                    <td class="center">{{ $item['cab_lok'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Ringkasan Saldo & Mutasi --}}
    <div class="summary-wrap">
        <table class="summary-table">
            <tr>
                <td style="width: 44%;">SALDO AWAL</td>
                <td class="num" style="width: 46%;">{{ number_format((float) $rk->saldo_awal, 2, '.', ',') }}</td>
                <td class="center" style="width: 10%;"></td>
            </tr>
            <tr>
                <td>MUTASI DB</td>
                <td class="num">{{ number_format((float) $rk->total_mutasi_debet, 2, '.', ',') }}</td>
                <td class="center"></td>
            </tr>
            <tr>
                <td>MUTASI KR</td>
                <td class="num">{{ number_format((float) $rk->total_mutasi_kredit, 2, '.', ',') }}</td>
                <td class="center"></td>
            </tr>
            <tr style="font-weight: bold;">
                <td>SALDO AKHIR</td>
                <td class="num">{{ number_format(abs((float) $rk->saldo_akhir), 2, '.', ',') }}</td>
                <td class="center">{{ $rk->saldo_akhir_dk ?: ((float) $rk->saldo_akhir >= 0 ? 'K' : 'D') }}</td>
            </tr>
        </table>
    </div>

    {{-- Kota, Tanggal & Penandatanganan --}}
    @if (! empty($rk->kota_cetak) || $rk->tanggal_cetak || ! empty($rk->nama_penandatangan))
        <div class="sig-wrap">
            <div class="sig-box">
                @if (! empty($rk->kota_cetak))
                    <div>{{ strtoupper((string) $rk->kota_cetak) }}</div>
                @endif
                @if ($rk->tanggal_cetak)
                    <div>Tgl : {{ $tanggalCetakFormatted }}</div>
                @endif
                <div class="sig-space"></div>
                <div>( {{ $rk->nama_penandatangan ?: '..............................' }} )</div>
                @if (! empty($rk->jabatan_penandatangan))
                    <div style="font-size: 0.9em; margin-top: 2px;">{{ $rk->jabatan_penandatangan }}</div>
                @endif
            </div>
        </div>
    @endif
</body>

</html>
