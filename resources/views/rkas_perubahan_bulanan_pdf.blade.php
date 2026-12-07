<!DOCTYPE html>
<html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Cetak RKAS Perubahan Bulanan</title>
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

            .signature-section {
                display: table;
                width: 100%;
                margin-top: 30px;
                page-break-inside: avoid;
            }

            .signature-box {
                display: table-cell;
                width: 33%;
                text-align: center;
                vertical-align: top;
            }

            .signature-space {
                height: 80px;
            }
        </style>
    </head>

    <body>
        @foreach ($rkaBulananData as $currentMonth => $monthData)
            <div style="page-break-after: {{ $loop->last ? 'auto' : 'always' }}">
                @include('partials.doc_kop_surat', ['docKey' => 'rkas_perubahan_rka_bulanan', 'sekolah' => $anggaran['sekolah'] ?? null])
                <div class="header">
                    <h3 class="uppercase font-bold">KERTAS KERJA RENCANA KEGIATAN DAN ANGGARAN SEKOLAH (RKAS PERUBAHAN)
                        PER BULAN
                        {{ strtoupper($currentMonth) }}</h3>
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
                </table>

                <!-- A. Penerimaan -->
                <div style="margin-bottom: 20px;">
                    <div class="font-bold uppercase" style="margin-bottom: 5px;">A. PENERIMAAN</div>
                    <div style="margin-bottom: 5px; font-style: italic;">Sumber Dana :</div>
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 120px;" class="text-center">No Kode</th>
                                <th class="text-center">Penerimaan</th>
                                <th style="width: 150px;" class="text-center">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>4.3.1.01.</td>
                                <td>{{ $anggaran['sumber_dana'] ?? 'BOSP Reguler' }}</td>
                                <td class="text-right">Rp. {{ number_format($anggaran['pagu_anggaran'], 0, ',', '.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- B. Belanja -->
                <div>
                    <div class="font-bold uppercase" style="margin-bottom: 5px;">B. BELANJA</div>
                    <table>
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 30px;">No.</th>
                                <th class="text-center" style="width: 100px;">Kode Rekening</th>
                                <th class="text-center" style="width: 80px;">Kode Program</th>
                                <th class="text-center">Uraian</th>
                                <th class="text-center" style="width: 50px;">Vol</th>
                                <th class="text-center" style="width: 60px;">Satuan</th>
                                <th class="text-center" style="width: 80px;">Tarif</th>
                                <th class="text-center" style="width: 100px;">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if (empty($monthData))
                                <tr>
                                    <td colspan="8" class="text-center">Tidak ada data belanja untuk bulan ini.</td>
                                </tr>
                            @else
                                @php $no = 1; @endphp
                                @foreach ($monthData as $programKode => $program)
                                    <!-- Program Row -->
                                    <tr class="bg-orange">
                                        <td class="text-center font-bold">{{ $no++ }}</td>
                                        <td></td>
                                        <td class="text-center font-bold">{{ $programKode }}</td>
                                        <td class="font-bold">{{ $program['uraian'] }}</td>
                                        <td class="text-center">-</td>
                                        <td class="text-center">-</td>
                                        <td class="text-center">-</td>
                                        <td class="text-right font-bold">
                                            {{ number_format($program['jumlah'], 0, ',', '.') }}</td>
                                    </tr>

                                    <!-- SubPrograms (Kegiatan) -->
                                    @if (!empty($program['sub_programs']))
                                        @foreach ($program['sub_programs'] as $subProgramKode => $subProgram)
                                            <tr class="bg-green">
                                                <td class="text-center font-bold">{{ $no++ }}</td>
                                                <td></td>
                                                <td class="text-center font-bold">{{ $subProgramKode }}</td>
                                                <td class="font-bold">{{ $subProgram['uraian'] }}</td>
                                                <td class="text-center">-</td>
                                                <td class="text-center">-</td>
                                                <td class="text-center">-</td>
                                                <td class="text-right font-bold">
                                                    {{ number_format($subProgram['jumlah'], 0, ',', '.') }}</td>
                                            </tr>

                                            <!-- UraianPrograms (Sub Kegiatan) -->
                                            @if (!empty($subProgram['uraian_programs']))
                                                @foreach ($subProgram['uraian_programs'] as $uraianKode => $uraianProgram)
                                                    <tr class="bg-teal">
                                                        <td class="text-center font-bold">{{ $no++ }}</td>
                                                        <td></td>
                                                        <td class="text-center font-bold">{{ $uraianKode }}</td>
                                                        <td class="font-bold">{{ $uraianProgram['uraian'] }}</td>
                                                        <td class="text-center">-</td>
                                                        <td class="text-center">-</td>
                                                        <td class="text-center">-</td>
                                                        <td class="text-right font-bold">
                                                            {{ number_format($uraianProgram['jumlah'], 0, ',', '.') }}
                                                        </td>
                                                    </tr>

                                                    <!-- Items -->
                                                    @if (!empty($uraianProgram['items']))
                                                        @foreach ($uraianProgram['items'] as $item)
                                                            <tr>
                                                                <td class="text-center">{{ $no++ }}</td>
                                                                <td class="text-center">{{ $item['kode_rekening'] }}
                                                                </td>
                                                                <td class="text-center">{{ $subProgramKode }}</td>
                                                                <td>{{ $item['uraian'] }}</td>
                                                                <td class="text-center">
                                                                    {{ $item['volume'] }}
                                                                </td>
                                                                <td class="text-center">{{ $item['satuan'] }}</td>
                                                                <td class="text-right">
                                                                    {{ number_format($item['tarif'], 0, ',', '.') }}
                                                                </td>
                                                                <td class="text-right font-bold">
                                                                    {{ number_format($item['jumlah'], 0, ',', '.') }}
                                                                </td>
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
                                    <td colspan="7" class="text-center uppercase">Jumlah Total</td>
                                    <td class="text-right">
                                        {{ number_format(collect($monthData)->sum('jumlah'), 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                <!-- Signatures -->
                <div class="signature-section">
                    <div class="signature-box">
                        <p>Mengetahui,</p>
                        <p>Komite Sekolah,</p>
                        <div class="signature-space"></div>
                        <p class="font-bold" style="text-decoration: underline;">
                            {{ $anggaran['komite'] ?? '....................' }}</p>
                    </div>

                    <div class="signature-box">
                        <p>Mengetahui,</p>
                        <p>Kepala Sekolah,</p>
                        <div class="signature-space"></div>
                        <p class="font-bold" style="text-decoration: underline;">
                            {{ $anggaran['kepala_sekolah'] ?? '....................' }}</p>
                        <p>{{ $anggaran['jenis_nip_kepala_sekolah'] ?? 'NIP' }}. {{ $anggaran['nip_kepala_sekolah'] ?? '-' }}</p>
                    </div>

                    <div class="signature-box">
                        <p>Kec. {{ $anggaran['sekolah']['kecamatan'] ?? '...' }},
                            {{ isset($anggaran['tanggal_perubahan']) ? \Carbon\Carbon::parse($anggaran['tanggal_perubahan'])->locale('id')->translatedFormat('d F Y') : '....................' }}
                        </p>
                        <p>Bendahara,</p>
                        <div class="signature-space"></div>
                        <p class="font-bold" style="text-decoration: underline;">
                            {{ $anggaran['bendahara'] ?? '....................' }}</p>
                        <p>{{ $anggaran['jenis_nip_bendahara'] ?? 'NIP' }}. {{ $anggaran['nip_bendahara'] ?? '-' }}</p>
                    </div>
                </div>
            </div>
        @endforeach

    </body>

</html>
