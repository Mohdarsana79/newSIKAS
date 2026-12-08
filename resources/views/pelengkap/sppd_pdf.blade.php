<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Surat Perintah Perjalanan Dinas (SPPD)</title>
    <style>
        @page {
            size: {{ $cssPaperSize ?? '210mm 330mm' }};
            margin: 1.2cm 1.4cm;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            font-size: {{ $fontSize ?? '10pt' }};
            line-height: 1.28;
            margin: 0;
            padding: 0;
            color: #000000;
        }

        .page-break {
            page-break-before: always;
        }

        .meta-top-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .meta-top-table td {
            padding: 1px 2px;
            vertical-align: top;
        }

        .doc-title {
            text-align: center;
            font-weight: bold;
            font-size: 1.12em;
            text-decoration: underline;
            margin: 6px 0 8px 0;
            letter-spacing: 0.3px;
        }

        .sppd-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .sppd-table td,
        .sppd-table th {
            border: 1px solid #000000;
            padding: 4px 6px;
            vertical-align: top;
        }

        .col-no {
            width: 5%;
            text-align: center;
        }

        .col-label {
            width: 40%;
        }

        .col-value {
            width: 55%;
        }

        .inner-table {
            width: 100%;
            border-collapse: collapse;
        }

        .inner-table td {
            border: none !important;
            padding: 0 2px !important;
            vertical-align: top;
        }

        .sub-table {
            width: 100%;
            border-collapse: collapse;
        }

        .sub-table td {
            border: none;
            padding: 1.5px 4px;
            vertical-align: top;
        }

        .footnote {
            font-size: 0.88em;
            font-style: italic;
            margin-top: 4px;
        }

        .sign-wrapper {
            width: 100%;
            margin-top: 12px;
            border-collapse: collapse;
        }

        .sign-wrapper td {
            border: none;
            vertical-align: top;
            padding: 1px 2px;
        }

        .visum-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .visum-table td {
            border: 1px solid #000000;
            padding: 5px 7px;
            vertical-align: top;
        }

        .visum-inner {
            width: 100%;
            border-collapse: collapse;
        }

        .visum-inner td {
            border: none !important;
            padding: 1px 2px !important;
            vertical-align: top;
        }

        .visum-sign {
            margin-top: 32px;
        }

        .bold-underline {
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>

<body>
@foreach ($items as $idx => $entry)
    @php
        /** @var \App\Models\Sppd $sppd */
        $sppd = $entry['sppd'];
        $pengikut = $entry['pengikut'] ?? [];
        $lamaTerbilang = $entry['lama_terbilang'] ?? '';
        $tglBerangkatFmt = $entry['tanggal_berangkat_fmt'] ?? '-';
        $tglKembaliFmt = $entry['tanggal_kembali_fmt'] ?? '-';
        $tglDikeluarkanFmt = $entry['tanggal_dikeluarkan_fmt'] ?? '-';
    @endphp

    @if ($idx > 0)
        <div class="page-break"></div>
    @endif

    {{-- HALAMAN 1: FORMULIR SPPD --}}
    @include('partials.doc_kop_surat', [
        'sekolah' => $sekolah,
        'docKey' => 'pelengkap_sppd',
    ])

    <table class="meta-top-table">
        <tr>
            <td style="width: 54%;"></td>
            <td style="width: 16%;">Lembar ke</td>
            <td style="width: 3%;">:</td>
            <td style="width: 27%;">{{ $sppd->lembar_ke ?: '................................................' }}</td>
        </tr>
        <tr>
            <td></td>
            <td>Kode No.</td>
            <td>:</td>
            <td>{{ $sppd->kode_no ?: '................................................' }}</td>
        </tr>
        <tr>
            <td></td>
            <td>Nomor</td>
            <td>:</td>
            <td><strong>{{ $sppd->nomor_sppd }}</strong></td>
        </tr>
    </table>

    <div class="doc-title">SURAT PERINTAH PERJALANAN DINAS (SPPD)</div>

    <table class="sppd-table">
        <tr>
            <td class="col-no">1.</td>
            <td class="col-label">{{ $sppd->ppk_jabatan ?: 'Pejabat Pembuat Komitmen (PPK)' }}</td>
            <td class="col-value">
                <div>{{ $sppd->ppk_nama }}</div>
                @if ($sppd->ppk_nip)
                    <div>NIP. {{ $sppd->ppk_nip }}</div>
                @endif
            </td>
        </tr>
        <tr>
            <td class="col-no">2.</td>
            <td class="col-label">Nama / NIP Pegawai yang melaksanakan perjalanan dinas</td>
            <td class="col-value">
                <div>{{ $sppd->pegawai_nama }}</div>
                @if ($sppd->pegawai_nip)
                    <div>NIP. {{ $sppd->pegawai_nip }}</div>
                @endif
            </td>
        </tr>
        <tr>
            <td class="col-no">3.</td>
            <td class="col-label">
                <div>a. Pangkat dan Golongan</div>
                <div>b. Jabatan / Instansi</div>
                <div>c. Tingkat Biaya Perjalanan Dinas</div>
            </td>
            <td class="col-value">
                <div>a. {{ $sppd->pegawai_pangkat_golongan ?: '-' }}</div>
                <div>b. {{ $sppd->pegawai_jabatan ?: '-' }}</div>
                <div>c. {{ $sppd->tingkat_biaya ?: '-' }}</div>
            </td>
        </tr>
        <tr>
            <td class="col-no">4.</td>
            <td class="col-label">Maksud Perjalanan Dinas</td>
            <td class="col-value">{!! nl2br(e($sppd->maksud_perjalanan)) !!}</td>
        </tr>
        <tr>
            <td class="col-no">5.</td>
            <td class="col-label">Alat angkutan yang dipergunakan</td>
            <td class="col-value">{{ $sppd->alat_angkutan ?: '-' }}</td>
        </tr>
        <tr>
            <td class="col-no">6.</td>
            <td class="col-label">
                <div>a. Tempat berangkat</div>
                <div>b. Tempat tujuan</div>
            </td>
            <td class="col-value">
                <div>a. {{ $sppd->tempat_berangkat }}</div>
                <div>b. {{ $sppd->tempat_tujuan }}</div>
            </td>
        </tr>
        <tr>
            <td class="col-no">7.</td>
            <td class="col-label">
                <div>a. Lamanya Perjalanan Dinas</div>
                <div>b. Tanggal berangkat</div>
                <div>c. Tanggal harus kembali / tiba di tempat baru *)</div>
            </td>
            <td class="col-value">
                <div>a. {{ $sppd->lama_perjalanan }} ({{ $lamaTerbilang }}) hari</div>
                <div>b. {{ $tglBerangkatFmt }}</div>
                <div>c. {{ $tglKembaliFmt }}</div>
            </td>
        </tr>
        <tr>
            <td class="col-no" rowspan="2">8.</td>
            <td class="col-label"><strong>Pengikut:</strong> Nama</td>
            <td class="col-value" style="padding: 0;">
                <table class="sub-table">
                    <tr>
                        <td style="width: 45%; border-right: 1px solid #000; font-weight: bold;">Tanggal Lahir</td>
                        <td style="width: 55%; font-weight: bold;">Keterangan</td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="col-label">
                @if (count($pengikut) > 0)
                    @foreach ($pengikut as $pIdx => $p)
                        <div>{{ $pIdx + 1 }}. {{ $p['nama'] ?? '-' }}</div>
                    @endforeach
                @else
                    <div>1. -</div>
                @endif
            </td>
            <td class="col-value" style="padding: 0;">
                <table class="sub-table">
                    @if (count($pengikut) > 0)
                        @foreach ($pengikut as $p)
                            <tr>
                                <td style="width: 45%; border-right: 1px solid #000;">{{ ($p['tanggal_lahir'] ?? '') !== '' ? $p['tanggal_lahir'] : '-' }}</td>
                                <td style="width: 55%;">{{ ($p['keterangan'] ?? '') !== '' ? $p['keterangan'] : '-' }}</td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td style="width: 45%; border-right: 1px solid #000;">-</td>
                            <td style="width: 55%;">-</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
        <tr>
            <td class="col-no">9.</td>
            <td class="col-label">
                <div>Pembebanan Anggaran</div>
                <div>a. Instansi</div>
                <div>b. Akun / Mata Anggaran Kegiatan (MAK)</div>
            </td>
            <td class="col-value">
                <div>&nbsp;</div>
                <div>a. {{ $sppd->instansi_pembebanan ?: '-' }}</div>
                <div>b. {{ $sppd->akun_mak ?: '-' }}</div>
            </td>
        </tr>
        <tr>
            <td class="col-no">10.</td>
            <td class="col-label">Keterangan lain-lain</td>
            <td class="col-value">{!! $sppd->keterangan_lain ? nl2br(e($sppd->keterangan_lain)) : '-' !!}</td>
        </tr>
    </table>

    <div class="footnote">*) Coret yang tidak perlu</div>

    <table class="sign-wrapper">
        <tr>
            <td style="width: 55%;"></td>
            <td style="width: 45%;">
                <table class="inner-table">
                    <tr>
                        <td style="width: 38%;">Dikeluarkan di</td>
                        <td style="width: 6%;">:</td>
                        <td>{{ $sppd->dikeluarkan_di ?: $sppd->tempat_berangkat }}</td>
                    </tr>
                    <tr>
                        <td>Tanggal</td>
                        <td>:</td>
                        <td>{{ $tglDikeluarkanFmt }}</td>
                    </tr>
                </table>
                <div style="margin-top: 4px; font-weight: bold;">{{ $sppd->ppk_jabatan ?: 'Pejabat Pembuat Komitmen,' }}</div>
                <div style="height: 46px;"></div>
                <div class="bold-underline">{{ strtoupper((string) $sppd->ppk_nama) }}</div>
                @if ($sppd->ppk_nip)
                    <div>NIP. {{ $sppd->ppk_nip }}</div>
                @endif
            </td>
        </tr>
    </table>

    {{-- HALAMAN 2: LEMBAR VISUM --}}
    <div class="page-break"></div>

    <table class="visum-table">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%;">
                <table class="visum-inner">
                    <tr>
                        <td style="width: 34%;"><strong>I.</strong> Berangkat dari</td>
                        <td style="width: 4%;">:</td>
                        <td>{{ $sppd->tempat_berangkat }}</td>
                    </tr>
                    <tr>
                        <td style="padding-left: 14px !important;">(Tempat Kedudukan)</td>
                        <td></td>
                        <td></td>
                    </tr>
                    <tr>
                        <td style="padding-left: 14px !important;">Ke</td>
                        <td>:</td>
                        <td>{{ $sppd->tempat_tujuan }}</td>
                    </tr>
                    <tr>
                        <td style="padding-left: 14px !important;">Pada Tanggal</td>
                        <td>:</td>
                        <td>{{ $tglBerangkatFmt }}</td>
                    </tr>
                </table>
                <div style="margin-top: 4px; font-weight: bold;">{{ $sppd->visum_berangkat_jabatan ?: 'Kepala / Atasan Langsung,' }}</div>
                <div style="height: 36px;"></div>
                <div class="bold-underline">{{ $sppd->visum_berangkat_nama ?: $sppd->ppk_nama }}</div>
                @if ($sppd->visum_berangkat_nip ?: $sppd->ppk_nip)
                    <div>NIP. {{ $sppd->visum_berangkat_nip ?: $sppd->ppk_nip }}</div>
                @endif
            </td>
        </tr>

        @foreach (['II', 'III', 'IV'] as $roman)
            <tr>
                <td>
                    <table class="visum-inner">
                        <tr>
                            <td style="width: 34%;"><strong>{{ $roman }}.</strong> Tiba di</td>
                            <td style="width: 4%;">:</td>
                            <td>.....................................................</td>
                        </tr>
                        <tr>
                            <td style="padding-left: 18px !important;">Pada Tanggal</td>
                            <td>:</td>
                            <td>.....................................................</td>
                        </tr>
                    </table>
                    <div style="margin-top: 3px; font-weight: bold;">Kepala / Pejabat Berwenang,</div>
                    <div class="visum-sign">
                        <div>(.....................................................)</div>
                        <div>NIP. ..............................................</div>
                    </div>
                </td>
                <td>
                    <table class="visum-inner">
                        <tr>
                            <td style="width: 34%;">Berangkat dari</td>
                            <td style="width: 4%;">:</td>
                            <td>.....................................................</td>
                        </tr>
                        <tr>
                            <td>Ke</td>
                            <td>:</td>
                            <td>.....................................................</td>
                        </tr>
                        <tr>
                            <td>Pada Tanggal</td>
                            <td>:</td>
                            <td>.....................................................</td>
                        </tr>
                    </table>
                    <div style="margin-top: 3px; font-weight: bold;">Kepala / Pejabat Berwenang,</div>
                    <div class="visum-sign">
                        <div>(.....................................................)</div>
                        <div>NIP. ..............................................</div>
                    </div>
                </td>
            </tr>
        @endforeach

        <tr>
            <td>
                <table class="visum-inner">
                    <tr>
                        <td style="width: 34%;"><strong>V.</strong> Tiba di</td>
                        <td style="width: 4%;">:</td>
                        <td>{{ $sppd->tempat_berangkat }}</td>
                    </tr>
                    <tr>
                        <td style="padding-left: 14px !important;">(Tempat Kedudukan)</td>
                        <td></td>
                        <td></td>
                    </tr>
                    <tr>
                        <td style="padding-left: 14px !important;">Pada Tanggal</td>
                        <td>:</td>
                        <td>{{ $tglKembaliFmt }}</td>
                    </tr>
                </table>
                <div style="margin-top: 4px; font-weight: bold;">{{ $sppd->ppk_jabatan ?: 'Pejabat Pembuat Komitmen,' }}</div>
                <div style="height: 36px;"></div>
                <div class="bold-underline">{{ strtoupper((string) $sppd->ppk_nama) }}</div>
                @if ($sppd->ppk_nip)
                    <div>NIP. {{ $sppd->ppk_nip }}</div>
                @endif
            </td>
            <td>
                <div style="text-align: justify;">
                    Telah diperiksa dengan keterangan bahwa perjalanan tersebut atas perintahnya dan semata-mata untuk kepentingan jabatan dalam waktu yang sesingkat-singkatnya.
                </div>
                <div style="margin-top: 4px; font-weight: bold;">{{ $sppd->ppk_jabatan ?: 'Pejabat Pembuat Komitmen,' }}</div>
                <div style="height: 36px;"></div>
                <div class="bold-underline">{{ strtoupper((string) $sppd->ppk_nama) }}</div>
                @if ($sppd->ppk_nip)
                    <div>NIP. {{ $sppd->ppk_nip }}</div>
                @endif
            </td>
        </tr>

        <tr>
            <td colspan="2">
                <strong>VI. Catatan Lain-Lain :</strong>
                {{ $sppd->catatan_lain_visum ?: '................................................................................................................................................' }}
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <div><strong>VII. PERHATIAN :</strong></div>
                <div style="text-align: justify;">
                    {{ $sppd->perhatian_visum ?: \App\Models\Sppd::DEFAULT_PERHATIAN_VISUM }}
                </div>
            </td>
        </tr>
    </table>
@endforeach
</body>

</html>
