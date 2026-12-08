<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Kwitansi & Rincian Biaya Perjalanan Dinas</title>
    <style>
        @page {
            size: {{ $cssPaperSize ?? '210mm 330mm' }};
            margin: 1.3cm 1.5cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: {{ $fontSize ?? '10pt' }};
            line-height: 1.35;
            margin: 0;
            padding: 0;
            color: #000000;
        }

        .page-break {
            page-break-before: always;
        }

        .rincian-box {
            border: 1.2px solid #000000;
            width: 100%;
            border-collapse: collapse;
        }

        .rincian-box td {
            vertical-align: top;
        }

        .rincian-header {
            border-bottom: 1.2px solid #000000;
            text-align: center;
            padding: 6px 8px;
            font-weight: bold;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .info-table td {
            padding: 2.5px 6px;
            vertical-align: top;
        }

        .cost-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        .cost-table td {
            padding: 2.5px 6px;
            vertical-align: top;
        }

        .text-right {
            text-align: right;
        }

        .total-line {
            border-top: 1px solid #000000;
            font-weight: bold;
        }

        .terbilang-row {
            text-align: center;
            padding: 8px 10px 10px 10px;
            border-bottom: 1.2px solid #000000;
        }

        .ttd-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .ttd-table td {
            border: 1.2px solid #000000;
            padding: 6px 8px;
            vertical-align: top;
            text-align: center;
        }

        .ttd-space {
            height: 56px;
        }

        .ttd-name {
            font-weight: bold;
            text-decoration: underline;
        }

        /* Halaman 2: Kwitansi */
        .kwitansi-title {
            text-align: center;
            font-weight: bold;
            font-size: 1.2em;
            letter-spacing: 2px;
            text-decoration: underline;
            margin: 8px 0 14px 0;
        }

        .kw-meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .kw-meta-table td {
            padding: 2px 4px;
            vertical-align: top;
        }

        .kw-body-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            margin-bottom: 12px;
        }

        .kw-body-table td {
            padding: 4px 4px;
            vertical-align: top;
        }

        .kw-sign-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border-top: 1.5px solid #000000;
            margin-top: 8px;
        }

        .kw-sign-table td {
            padding: 8px 8px 4px 8px;
            vertical-align: top;
            text-align: center;
            border-right: 1px solid #000000;
        }

        .kw-sign-table td:last-child {
            border-right: none;
        }
    </style>
</head>

<body>
@foreach ($items as $idx => $entry)
    @php
        /** @var \App\Models\KwitansiPerjis $perjis */
        $perjis = $entry['perjis'];
        $grouped = $entry['grouped'];
        $tglTugasFmt = $entry['tanggal_tugas_fmt'] ?? '-';
        $tglKwitansiFmt = $entry['tanggal_kwitansi_fmt'] ?? '-';
        $untukKeperluan = $entry['untuk_keperluan'] ?? '';
        $formatRp = fn ($val) => number_format((float) $val, 0, ',', '.');
        $formatQty = function ($val) {
            $f = (float) $val;
            return abs($f - round($f)) < 0.0001 ? (string) ((int) round($f)) : rtrim(rtrim(number_format($f, 2, ',', '.'), '0'), ',');
        };
    @endphp

    @if ($idx > 0)
        <div class="page-break"></div>
    @endif

    {{-- HALAMAN 1: RINCIAN BIAYA PERJALANAN DINAS --}}
    <table class="rincian-box">
        <tr>
            <td class="rincian-header">
                <div style="font-size: 1.08em;">RINCIAN BIAYA PERJALANAN DINAS</div>
                <div>Nomor : {{ $perjis->nomor_rincian }}</div>
            </td>
        </tr>
        <tr>
            <td style="padding: 6px 8px; border-bottom: 1.2px solid #000000;">
                <table class="info-table">
                    <tr>
                        <td style="width: 30%;">Nama Pejabat yang Ditugaskan</td>
                        <td style="width: 3%;">:</td>
                        <td><strong>{{ $perjis->peserta_nama }}</strong></td>
                    </tr>
                    <tr>
                        <td>Jabatan</td>
                        <td>:</td>
                        <td>{{ $perjis->peserta_jabatan ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td>Pangkat / Gol.</td>
                        <td>:</td>
                        <td>{{ $perjis->peserta_pangkat_golongan ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td>Tempat Tujuan Tugas</td>
                        <td>:</td>
                        <td>{{ $perjis->tempat_tujuan }}</td>
                    </tr>
                    <tr>
                        <td>Tanggal Tugas</td>
                        <td>:</td>
                        <td>{{ $tglTugasFmt }}</td>
                    </tr>
                    <tr>
                        <td>Lama Dinas</td>
                        <td>:</td>
                        <td>{{ $perjis->lama_dinas }} &nbsp; hari</td>
                    </tr>
                    <tr>
                        <td>Tingkat Perjalanan Dinas</td>
                        <td>:</td>
                        <td>{{ $perjis->tingkat_perjalanan ?: '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding: 8px 8px 2px 8px;">
                <table class="cost-table">
                    {{-- a. Uang Harian --}}
                    @if (count($grouped['uang_harian'] ?? []) > 0)
                        <tr>
                            <td colspan="7" style="font-weight: bold;">a. Uang Harian Perjalanan Dinas :</td>
                        </tr>
                        @foreach ($grouped['uang_harian'] as $row)
                            <tr>
                                <td style="width: 4%;">-</td>
                                <td style="width: 42%;">{{ $row['uraian'] ?? '-' }}</td>
                                <td style="width: 3%;">:</td>
                                <td style="width: 8%;" class="text-right">{{ $formatQty($row['qty'] ?? 0) }}</td>
                                <td style="width: 4%; text-align: center;">X</td>
                                <td style="width: 19%;">Rp &nbsp;<span style="float: right;">{{ $formatRp($row['tarif'] ?? 0) }}</span></td>
                                <td style="width: 20%;">=&nbsp;&nbsp;Rp &nbsp;<span style="float: right;">{{ $formatRp($row['subtotal'] ?? 0) }}</span></td>
                            </tr>
                        @endforeach
                    @endif

                    {{-- b. Biaya Transportasi --}}
                    @if (count($grouped['transportasi'] ?? []) > 0)
                        <tr>
                            <td colspan="7" style="font-weight: bold; padding-top: 6px;">b. Biaya Transportasi :</td>
                        </tr>
                        @foreach ($grouped['transportasi'] as $row)
                            <tr>
                                <td style="width: 4%;">-</td>
                                <td style="width: 42%;">{{ $row['uraian'] ?? '-' }}</td>
                                <td style="width: 3%;">:</td>
                                <td style="width: 8%;" class="text-right">{{ $formatQty($row['qty'] ?? 0) }}</td>
                                <td style="width: 4%; text-align: center;">X</td>
                                <td style="width: 19%;">Rp &nbsp;<span style="float: right;">{{ $formatRp($row['tarif'] ?? 0) }}</span></td>
                                <td style="width: 20%;">=&nbsp;&nbsp;Rp &nbsp;<span style="float: right;">{{ $formatRp($row['subtotal'] ?? 0) }}</span></td>
                            </tr>
                        @endforeach
                    @endif

                    {{-- c. Biaya Penginapan --}}
                    @if (count($grouped['penginapan'] ?? []) > 0)
                        <tr>
                            <td colspan="7" style="font-weight: bold; padding-top: 6px;">c. Biaya Penginapan :</td>
                        </tr>
                        @foreach ($grouped['penginapan'] as $row)
                            <tr>
                                <td style="width: 4%;">-</td>
                                <td style="width: 42%;">{{ $row['uraian'] ?? '-' }}</td>
                                <td style="width: 3%;">:</td>
                                <td style="width: 8%;" class="text-right">{{ $formatQty($row['qty'] ?? 0) }}</td>
                                <td style="width: 4%; text-align: center;">X</td>
                                <td style="width: 19%;">Rp &nbsp;<span style="float: right;">{{ $formatRp($row['tarif'] ?? 0) }}</span></td>
                                <td style="width: 20%;">=&nbsp;&nbsp;Rp &nbsp;<span style="float: right;">{{ $formatRp($row['subtotal'] ?? 0) }}</span></td>
                            </tr>
                        @endforeach
                    @endif

                    {{-- d. Biaya Lainnya --}}
                    @if (count($grouped['lainnya'] ?? []) > 0)
                        <tr>
                            <td colspan="7" style="font-weight: bold; padding-top: 6px;">d. Biaya Lainnya :</td>
                        </tr>
                        @foreach ($grouped['lainnya'] as $row)
                            <tr>
                                <td style="width: 4%;">-</td>
                                <td style="width: 42%;">{{ $row['uraian'] ?? '-' }}</td>
                                <td style="width: 3%;">:</td>
                                <td style="width: 8%;" class="text-right">{{ $formatQty($row['qty'] ?? 0) }}</td>
                                <td style="width: 4%; text-align: center;">X</td>
                                <td style="width: 19%;">Rp &nbsp;<span style="float: right;">{{ $formatRp($row['tarif'] ?? 0) }}</span></td>
                                <td style="width: 20%;">=&nbsp;&nbsp;Rp &nbsp;<span style="float: right;">{{ $formatRp($row['subtotal'] ?? 0) }}</span></td>
                            </tr>
                        @endforeach
                    @endif

                    <tr>
                        <td colspan="5" class="text-right" style="padding-top: 12px; font-weight: bold;">JUMLAH BIAYA</td>
                        <td style="padding-top: 12px; text-align: center; font-weight: bold;">=</td>
                        <td class="total-line" style="padding-top: 12px;">
                            Rp &nbsp;<span style="float: right;">{{ $formatRp($perjis->jumlah_biaya) }}</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="terbilang-row">
                <strong>Terbilang :</strong> <em>{{ $perjis->terbilang }}</em>
            </td>
        </tr>
        <tr>
            <td style="padding: 0;">
                <table class="ttd-table" style="border: none;">
                    <tr>
                        <td style="width: 34%; border-left: none; border-top: none; border-bottom: none;">
                            <div>Mengetahui/Menyetujui</div>
                            <div>{{ $perjis->kpa_jabatan ?: 'Kuasa Pengguna Anggaran' }}</div>
                            <div>{{ $sekolah?->nama_sekolah ?? '' }}</div>
                            <div class="ttd-space"></div>
                            <div class="ttd-name">{{ strtoupper((string) ($perjis->kpa_nama ?: '-')) }}</div>
                            @if ($perjis->kpa_nip)
                                <div>NIP. {{ $perjis->kpa_nip }}</div>
                            @endif
                        </td>
                        <td style="width: 33%; border-top: none; border-bottom: none;">
                            <div>Tanggal, {{ $tglKwitansiFmt }}</div>
                            <div>{{ $perjis->bendahara_jabatan ?: 'Bendahara Pengeluaran Pembantu' }}</div>
                            <div class="ttd-space" style="height: 70px;"></div>
                            <div class="ttd-name">{{ strtoupper((string) ($perjis->bendahara_nama ?: '-')) }}</div>
                            @if ($perjis->bendahara_nip)
                                <div>NIP. {{ $perjis->bendahara_nip }}</div>
                            @endif
                        </td>
                        <td style="width: 33%; border-right: none; border-top: none; border-bottom: none;">
                            <div>Tanggal, {{ $tglKwitansiFmt }}</div>
                            <div>Penerima</div>
                            <div>{{ $perjis->penerima_jabatan ?: 'Peserta Perjalanan Dinas' }}</div>
                            <div class="ttd-space"></div>
                            <div class="ttd-name">{{ strtoupper((string) $perjis->peserta_nama) }}</div>
                            @if ($perjis->peserta_nip)
                                <div>NIP. {{ $perjis->peserta_nip }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- HALAMAN 2: KWITANSI --}}
    <div class="page-break"></div>

    @include('partials.doc_kop_surat', [
        'sekolah' => $sekolah,
        'docKey' => 'pelengkap_kwitansi_perjis',
    ])

    <div class="kwitansi-title">KWITANSI</div>

    <table class="kw-meta-table">
        <tr>
            <td style="width: 24%;">Tahun Anggaran</td>
            <td style="width: 3%;">:</td>
            <td>{{ $perjis->tahun_anggaran }}</td>
        </tr>
        <tr>
            <td>Kode Sub Kegiatan</td>
            <td>:</td>
            <td>{{ $perjis->kode_sub_kegiatan ?: '-' }}</td>
        </tr>
        <tr>
            <td>Kode Rekening</td>
            <td>:</td>
            <td>{{ $perjis->kode_rekening ?: '-' }}</td>
        </tr>
        <tr>
            <td>No. Bukti</td>
            <td>:</td>
            <td>{{ $perjis->no_bukti ?: '-' }}</td>
        </tr>
    </table>

    <table class="kw-body-table">
        <tr>
            <td style="width: 24%;">Terima dari</td>
            <td style="width: 3%;">:</td>
            <td>{{ $perjis->terima_dari }}</td>
        </tr>
        <tr>
            <td>Uang sejumlah</td>
            <td>:</td>
            <td>
                <strong>Rp &nbsp; {{ $formatRp($perjis->jumlah_biaya) }},-</strong>
                &nbsp;&nbsp;<em>{{ $perjis->terbilang }}</em>
            </td>
        </tr>
        <tr>
            <td>Untuk keperluan</td>
            <td>:</td>
            <td>{!! nl2br(e($untukKeperluan)) !!}</td>
        </tr>
    </table>

    <table class="kw-sign-table">
        <tr>
            <td style="width: 34%;">
                <div>Mengetahui/Menyetujui</div>
                <div>{{ $perjis->kpa_jabatan ?: 'Kuasa Pengguna Anggaran' }}</div>
                <div>{{ $sekolah?->nama_sekolah ?? '' }}</div>
                <div class="ttd-space"></div>
                <div class="ttd-name">{{ strtoupper((string) ($perjis->kpa_nama ?: '-')) }}</div>
                @if ($perjis->kpa_nip)
                    <div>NIP. {{ $perjis->kpa_nip }}</div>
                @endif
            </td>
            <td style="width: 33%;">
                <div>Tanggal, {{ $tglKwitansiFmt }}</div>
                <div>Yang Membayar</div>
                <div>{{ $perjis->bendahara_jabatan ?: 'Bendahara Pengeluaran Pembantu' }}</div>
                <div class="ttd-space"></div>
                <div class="ttd-name">{{ strtoupper((string) ($perjis->bendahara_nama ?: '-')) }}</div>
                @if ($perjis->bendahara_nip)
                    <div>NIP. {{ $perjis->bendahara_nip }}</div>
                @endif
            </td>
            <td style="width: 33%;">
                <div>Tanggal, {{ $tglKwitansiFmt }}</div>
                <div>Yang Menerima</div>
                <div>{{ $perjis->penerima_jabatan ?: 'Peserta Perjalanan Dinas' }}</div>
                <div class="ttd-space"></div>
                <div class="ttd-name">{{ strtoupper((string) $perjis->peserta_nama) }}</div>
                @if ($perjis->peserta_nip)
                    <div>NIP. {{ $perjis->peserta_nip }}</div>
                @endif
            </td>
        </tr>
    </table>
@endforeach
</body>

</html>
