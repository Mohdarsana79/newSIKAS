<!DOCTYPE html>
<html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Cetak RKAS Tahapan V.2</title>
        <style>
            @page {
                size: {{ $paper_size ?? 'A4' }} {{ $orientation ?? 'portrait' }};
                margin: 1.5cm;
            }

            body {
                font-family: Arial, sans-serif;
                font-size: {{ $font_size ?? '11pt' }};
                line-height: 1.3;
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

            .uppercase {
                text-transform: uppercase;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 10px;
            }

            th,
            td {
                border: 1px solid #000;
                padding: 4px 6px;
                vertical-align: top;
            }

            thead th {
                background-color: #f0f0f0;
            }

            .no-border_table,
            .no-border_table td {
                border: none;
            }

            .header {
                text-align: center;
                margin-bottom: 20px;
            }

            .header h2,
            .header h3 {
                margin: 5px 0;
            }

            .bg-grey {
                background-color: #f2f2f2;
            }

            .bg-orange {
                background-color: #ffd8a8;
            }

            .bg-green {
                background-color: #b2f2bb;
            }

            .bg-teal {
                background-color: #96f2d7;
            }

            .strict-border {
                border-collapse: collapse;
            }

            .strict-border,
            .strict-border th,
            .strict-border td {
                border: 1px solid #000;
            }

            .accounting {
                mso-number-format: "\#\,\#\#0";
                text-align: right;
                white-space: nowrap;
            }

            .text-string {
                mso-number-format: "\@";
            }

            .signature-space {
                height: 80px;
            }
        </style>
    </head>

    <body>
        @include('partials.doc_kop_surat', ['docKey' => 'rkas_perubahan_rka_tahapan_v2', 'sekolah' => $anggaran['sekolah'] ?? null])
        <div class="header">
            <h3 class="uppercase font-bold">KERTAS KERJA RENCANA KEGIATAN DAN ANGGARAN SEKOLAH (RKAS) PER TAHAP</h3>
            <h4 class="uppercase font-bold">TAHUN ANGGARAN : {{ $anggaran['tahun_anggaran'] }}</h4>
        </div>

        <!-- School Profile -->
        <table class="no-border_table" style="width: auto; margin-bottom: 15px;">
            <tr>
                <td style="width: 150px;">NPSN</td>
                <td style="width: 10px;">:</td>
                <td>{{ $anggaran['sekolah']['npsn'] ?? '-' }}</td>
            </tr>
            <tr>
                <td>Nama Sekolah</td>
                <td>:</td>
                <td>{{ $anggaran['sekolah']['nama_sekolah'] ?? '-' }}</td>
            </tr>
            <tr>
                <td>Alamat</td>
                <td>:</td>
                <td>{{ $anggaran['sekolah']['alamat'] ?? '-' }}</td>
            </tr>
            <tr>
                <td>Kabupaten/Kota</td>
                <td>:</td>
                <td>{{ $anggaran['sekolah']['kabupaten_kota'] ?? '-' }}</td>
            </tr>
            <tr>
                <td>Provinsi</td>
                <td>:</td>
                <td>{{ $anggaran['sekolah']['provinsi'] ?? '-' }}</td>
            </tr>
            <tr>
                <td>Tahap</td>
                <td>:</td>
                <td>I dan II</td>
            </tr>
        </table>

        <!-- A. Penerimaan -->
        <div style="margin-bottom: 20px;">
            <div class="font-bold uppercase" style="margin-bottom: 5px;">A. PENERIMAAN</div>
            <div style="margin-bottom: 5px; font-style: italic;">Sumber Dana :</div>
            <table class="strict-border">
                <thead>
                    <tr>
                        <th style="width: 15%;" class="text-center">No Kode</th>
                        <th class="text-center">Penerimaan</th>
                        <th style="width: 20%;" class="text-center">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="text-center text-string">4.3.1.01.</td>
                        <td>{{ $anggaran['sumber_dana'] ?? 'BOSP Reguler' }}</td>
                        @if ($is_excel ?? false)
                            <td class="accounting">{{ number_format($anggaran['pagu_anggaran'], 0, '.', ',') }}</td>
                        @else
                            <td class="text-right">Rp. {{ number_format($anggaran['pagu_anggaran'], 0, ',', '.') }}</td>
                        @endif
                    </tr>
                    <tr class="bg-grey font-bold">
                        <td colspan="2" class="text-center">Total Penerimaan</td>
                        @if ($is_excel ?? false)
                            <td class="accounting">{{ number_format($anggaran['pagu_anggaran'], 0, '.', ',') }}</td>
                        @else
                            <td class="text-right">Rp. {{ number_format($anggaran['pagu_anggaran'], 0, ',', '.') }}</td>
                        @endif
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- B. Belanja -->
        <div>
            <div class="font-bold uppercase" style="margin-bottom: 5px;">B. BELANJA</div>
            <table class="strict-border">
                <thead>
                    <tr>
                        <th rowspan="3" class="text-center" style="width: 3%;">No.</th>
                        <th rowspan="3" class="text-center" style="width: 10%;">Kode Rekening</th>
                        <th rowspan="3" class="text-center" style="width: 8%;">Kode Program</th>
                        <th rowspan="3" class="text-center">Uraian</th>
                        <th colspan="5" class="text-center">Rincian Perhitungan</th>
                        <th rowspan="3" class="text-center" style="width: 10%;">Jumlah</th>
                        <th colspan="2" rowspan="2" class="text-center">Tahap</th>
                    </tr>
                    <tr>
                        <th rowspan="2" class="text-center" style="width: 5%;">Volume</th>
                        <th colspan="2" class="text-center">Tahap</th>
                        <th rowspan="2" class="text-center" style="width: 6%;">Satuan</th>
                        <th rowspan="2" class="text-center" style="width: 8%;">Tarif Harga</th>
                    </tr>
                    <tr>
                        <th class="text-center" style="width: 4%;">T1</th>
                        <th class="text-center" style="width: 4%;">T2</th>
                        <th class="text-center" style="width: 8%;">1</th>
                        <th class="text-center" style="width: 8%;">2</th>
                    </tr>
                </thead>
                <tbody>
                    @php $no = 1; @endphp
                    @foreach ($tahapanData as $programKode => $program)
                        @php
                            $activeSubPrograms = collect($program['sub_programs'] ?? [])->filter(function($sub) {
                                return ($sub['jumlah'] ?? 0) > 0;
                            });
                        @endphp
                        @if (($program['jumlah'] ?? 0) > 0 && $activeSubPrograms->isNotEmpty())
                            <!-- Program Row -->
                            <tr class="bg-orange">
                                <td class="text-center font-bold" style="text-align: center; vertical-align: middle;">{{ $no++ }}</td>
                                <td></td>
                                <td class="text-center font-bold text-string" style="text-align: center; vertical-align: middle;">{{ $programKode }}</td>
                                <td class="font-bold">{{ $program['uraian'] }}</td>
                                <td class="text-center">-</td>
                                <td class="text-center">-</td>
                                <td class="text-center">-</td>
                                <td class="text-center">-</td>
                                <td class="text-center">-</td>
                                @if ($is_excel ?? false)
                                    <td class="accounting font-bold">{{ number_format($program['jumlah'], 0, '.', ',') }}</td>
                                    <td class="accounting font-bold">{{ number_format($program['tahap1'], 0, '.', ',') }}</td>
                                    <td class="accounting font-bold">{{ number_format($program['tahap2'], 0, '.', ',') }}</td>
                                @else
                                    <td class="text-right font-bold">{{ number_format($program['jumlah'], 0, ',', '.') }}</td>
                                    <td class="text-right font-bold">{{ number_format($program['tahap1'], 0, ',', '.') }}</td>
                                    <td class="text-right font-bold">{{ number_format($program['tahap2'], 0, ',', '.') }}</td>
                                @endif
                            </tr>

                            <!-- SubPrograms (Kegiatan) -->
                            @foreach ($activeSubPrograms as $subProgramKode => $subProgram)
                                @php
                                    $activeUraians = collect($subProgram['uraian_programs'] ?? [])->filter(function($ur) {
                                        return ($ur['jumlah'] ?? 0) > 0;
                                    });
                                @endphp
                                @if (($subProgram['jumlah'] ?? 0) > 0 && $activeUraians->isNotEmpty())
                                    <tr class="bg-green">
                                        <td class="text-center font-bold" style="text-align: center; vertical-align: middle;">{{ $no++ }}</td>
                                        <td></td>
                                        <td class="text-center font-bold text-string" style="text-align: center; vertical-align: middle;">{{ $subProgramKode }}</td>
                                        <td class="font-bold">{{ $subProgram['uraian'] }}</td>
                                        <td class="text-center">-</td>
                                        <td class="text-center">-</td>
                                        <td class="text-center">-</td>
                                        <td class="text-center">-</td>
                                        <td class="text-center">-</td>
                                        @if ($is_excel ?? false)
                                            <td class="accounting font-bold">{{ number_format($subProgram['jumlah'], 0, '.', ',') }}</td>
                                            <td class="accounting font-bold">{{ number_format($subProgram['tahap1'], 0, '.', ',') }}</td>
                                            <td class="accounting font-bold">{{ number_format($subProgram['tahap2'], 0, '.', ',') }}</td>
                                        @else
                                            <td class="text-right font-bold">{{ number_format($subProgram['jumlah'], 0, ',', '.') }}</td>
                                            <td class="text-right font-bold">{{ number_format($subProgram['tahap1'], 0, ',', '.') }}</td>
                                            <td class="text-right font-bold">{{ number_format($subProgram['tahap2'], 0, ',', '.') }}</td>
                                        @endif
                                    </tr>

                                    <!-- UraianPrograms (Sub Kegiatan) -->
                                    @foreach ($activeUraians as $uraianKode => $uraianProgram)
                                        @php
                                            $activeItems = collect($uraianProgram['items'] ?? [])->filter(function($item) {
                                                return ($item['volume'] ?? 0) > 0 || ($item['jumlah'] ?? 0) > 0;
                                            });
                                        @endphp
                                        @if (($uraianProgram['jumlah'] ?? 0) > 0 && $activeItems->isNotEmpty())
                                            <tr class="bg-teal">
                                                <td class="text-center font-bold" style="text-align: center; vertical-align: middle;">{{ $no++ }}</td>
                                                <td></td>
                                                <td class="text-center font-bold text-string" style="text-align: center; vertical-align: middle;">{{ $uraianKode }}</td>
                                                <td class="font-bold">{{ $uraianProgram['uraian'] }}</td>
                                                <td class="text-center">-</td>
                                                <td class="text-center">-</td>
                                                <td class="text-center">-</td>
                                                <td class="text-center">-</td>
                                                <td class="text-center">-</td>
                                                @if ($is_excel ?? false)
                                                    <td class="accounting font-bold">{{ number_format($uraianProgram['jumlah'], 0, '.', ',') }}</td>
                                                    <td class="accounting font-bold">{{ number_format($uraianProgram['tahap1'], 0, '.', ',') }}</td>
                                                    <td class="accounting font-bold">{{ number_format($uraianProgram['tahap2'], 0, '.', ',') }}</td>
                                                @else
                                                    <td class="text-right font-bold">{{ number_format($uraianProgram['jumlah'], 0, ',', '.') }}</td>
                                                    <td class="text-right font-bold">{{ number_format($uraianProgram['tahap1'], 0, ',', '.') }}</td>
                                                    <td class="text-right font-bold">{{ number_format($uraianProgram['tahap2'], 0, ',', '.') }}</td>
                                                @endif
                                            </tr>

                                            <!-- Items -->
                                            @foreach ($activeItems as $item)
                                                @php
                                                    $monthsT1 = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni'];
                                                    $monthsT2 = ['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                                                    $volT1 = 0;
                                                    $volT2 = 0;
                                                    
                                                    if(isset($item['bulanan'])) {
                                                        foreach($monthsT1 as $m) {
                                                            if(isset($item['bulanan'][$m])) {
                                                                $volT1 += $item['bulanan'][$m]['volume'] ?? 0;
                                                            }
                                                        }
                                                        foreach($monthsT2 as $m) {
                                                            if(isset($item['bulanan'][$m])) {
                                                                $volT2 += $item['bulanan'][$m]['volume'] ?? 0;
                                                            }
                                                        }
                                                    }
                                                    $volTotal = $volT1 + $volT2;
                                                @endphp
                                                <tr>
                                                    <td class="text-center" style="text-align: center; vertical-align: middle;">{{ $no++ }}</td>
                                                    <td class="text-center text-string" style="text-align: center; vertical-align: middle;">{{ $item['kode_rekening'] }}</td>
                                                    <td class="text-center text-string" style="text-align: center; vertical-align: middle;">{{ $uraianKode }}</td>
                                                    <td>{{ $item['uraian'] }}</td>
                                                    <td class="text-center">{{ $volTotal }}</td>
                                                    <td class="text-center">{{ $volT1 }}</td>
                                                    <td class="text-center">{{ $volT2 }}</td>
                                                    <td class="text-center">{{ $item['satuan'] }}</td>
                                                    @if ($is_excel ?? false)
                                                        <td class="accounting">{{ number_format($item['harga_satuan'] ?? $item['tarif'] ?? 0, 0, '.', ',') }}</td>
                                                        <td class="accounting font-bold">{{ number_format($item['jumlah'], 0, '.', ',') }}</td>
                                                        <td class="accounting">{{ $item['tahap1'] > 0 ? number_format($item['tahap1'], 0, '.', ',') : '0' }}</td>
                                                        <td class="accounting">{{ $item['tahap2'] > 0 ? number_format($item['tahap2'], 0, '.', ',') : '0' }}</td>
                                                    @else
                                                        <td class="text-right">{{ number_format($item['harga_satuan'] ?? $item['tarif'] ?? 0, 0, ',', '.') }}</td>
                                                        <td class="text-right font-bold">{{ number_format($item['jumlah'], 0, ',', '.') }}</td>
                                                        <td class="text-right">{{ $item['tahap1'] > 0 ? number_format($item['tahap1'], 0, ',', '.') : '0' }}</td>
                                                        <td class="text-right">{{ $item['tahap2'] > 0 ? number_format($item['tahap2'], 0, ',', '.') : '0' }}</td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        @endif
                                    @endforeach
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    <!-- Grand Total -->
                    <tr class="bg-grey font-bold" style="border-top: 2px solid black;">
                        <td colspan="9" class="text-center uppercase">Jumlah Total</td>
                        @if ($is_excel ?? false)
                            <td class="accounting">
                                {{ isset($totalTahap1) && isset($totalTahap2) ? number_format($totalTahap1 + $totalTahap2, 0, '.', ',') : '0' }}
                            </td>
                            <td class="accounting">
                                {{ isset($totalTahap1) ? number_format($totalTahap1, 0, '.', ',') : '0' }}
                            </td>
                            <td class="accounting">
                                {{ isset($totalTahap2) ? number_format($totalTahap2, 0, '.', ',') : '0' }}
                            </td>
                        @else
                            <td class="text-right">
                                {{ isset($totalTahap1) && isset($totalTahap2) ? number_format($totalTahap1 + $totalTahap2, 0, ',', '.') : '0' }}
                            </td>
                            <td class="text-right">
                                {{ isset($totalTahap1) ? number_format($totalTahap1, 0, ',', '.') : '0' }}
                            </td>
                            <td class="text-right">
                                {{ isset($totalTahap2) ? number_format($totalTahap2, 0, ',', '.') : '0' }}
                            </td>
                        @endif
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Signatures -->
        <table class="no-border_table" style="width: 100%; margin-top: 30px; page-break-inside: avoid;">
            <tr>
                <td style="width: 33%; text-align: center; vertical-align: top;">
                    <p>Mengetahui,</p>
                    <p>Komite Sekolah,</p>
                    <div class="signature-space"></div>
                    <p class="font-bold" style="text-decoration: underline;">
                        {{ $anggaran['komite'] ?? '....................' }}</p>
                </td>
                <td style="width: 33%; text-align: center; vertical-align: top;">
                    <p>Mengetahui,</p>
                    <p>Kepala Sekolah,</p>
                    <div class="signature-space"></div>
                    <p class="font-bold" style="text-decoration: underline;">
                        {{ $anggaran['kepala_sekolah'] ?? '....................' }}</p>
                    <p>{{ $anggaran['jenis_nip_kepala_sekolah'] ?? 'NIP' }}. {{ $anggaran['nip_kepala_sekolah'] ?? '-' }}</p>
                </td>
                <td style="width: 33%; text-align: center; vertical-align: top;">
                    <p>Kec. {{ $anggaran['sekolah']['kecamatan'] ?? '...' }},
                        {{ isset($anggaran['tanggal_perubahan']) ? \Carbon\Carbon::parse($anggaran['tanggal_perubahan'])->locale('id')->translatedFormat('d F Y') : (isset($anggaran['tanggal_cetak']) ? \Carbon\Carbon::parse($anggaran['tanggal_cetak'])->locale('id')->translatedFormat('d F Y') : '....................') }}
                    </p>
                    <p>Bendahara,</p>
                    <div class="signature-space"></div>
                    <p class="font-bold" style="text-decoration: underline;">
                        {{ $anggaran['bendahara'] ?? '....................' }}</p>
                    <p>{{ $anggaran['jenis_nip_bendahara'] ?? 'NIP' }}. {{ $anggaran['nip_bendahara'] ?? '-' }}</p>
                </td>
            </tr>
        </table>

    </body>

</html>
