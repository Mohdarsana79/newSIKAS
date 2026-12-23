@php
    $babLabel = $babLabel ?? 'BAB IV';
    $part = $part ?? 'all'; // all | programs | rkas
    $pairedByKode = [];
    foreach ($paired['programs'] ?? [] as $p) {
        $pairedByKode[$p['kode']] = $p;
    }
    $fmtQty = static fn ($val) => floor((float)$val) == (float)$val
        ? number_format((float)$val, 0, ',', '.')
        : rtrim(rtrim(number_format((float)$val, 2, ',', '.'), '0'), ',');
    $monthLabels = \App\Services\Pbd\PbdReportDataPairingService::MONTH_LABELS;
@endphp

@if (in_array($part, ['all', 'programs'], true))
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="{{ $part === 'programs' ? 'bab3' : 'bab4' }}">{{ $babLabel }}<br>RENCANA KERJA TAHUNAN (RKTS/RKT){{ $part === 'all' ? ' DAN RKAS' : '' }} {{ $plan->tahun_perencanaan }}</div>

    <h3 data-toc-id="bab4_a">A. Prinsip Penyusunan</h3>
    <p class="indent">{{ $rkt['prinsip_penyusunan'] ?? '' }}</p>

    <h3 data-toc-id="bab4_b">B. Matriks Rencana Kerja Tahunan {{ $plan->tahun_perencanaan }}</h3>
    <table class="data" style="font-size:8pt;">
        <thead>
            <tr>
                <th class="nowrap" style="width:7%;">Kode</th>
                <th style="width:27%;">Program/Kegiatan</th>
                <th style="width:14%;">Jadwal</th>
                <th style="width:18%;">Penanggung Jawab</th>
                <th style="width:19%;">Indikator</th>
                <th class="nowrap" style="width:15%;">Biaya (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rkt['programs'] ?? [] as $prog)
                @php $biaya = (float) ($pairedByKode[$prog['kode']]['total_biaya'] ?? 0); @endphp
                <tr>
                    <td class="text-center">{{ $prog['kode'] }}</td>
                    <td>{{ $prog['nama_program'] }}</td>
                    <td>{{ $prog['waktu'] }}</td>
                    <td>{{ $prog['penanggung_jawab'] }}</td>
                    <td>{{ $prog['indikator_keberhasilan'] }}</td>
                    <td class="text-right">{{ $biaya > 0 ? number_format($biaya, 0, ',', '.') : 'Non-anggaran' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3 data-toc-id="bab4_c">C. Lembar Program Kegiatan</h3>
    @foreach ($rkt['programs'] ?? [] as $prog)
        @php $pData = $pairedByKode[$prog['kode']] ?? null; @endphp
        <div style="margin-top:10px;page-break-inside:avoid;">
            <p class="text-bold" style="margin-bottom:3px;">{{ $prog['kode'] }}. {{ $prog['nama_program'] }}</p>
            <table class="data" style="font-size:8pt;">
                <thead><tr><th style="width:26%;">Komponen</th><th style="width:74%;">Uraian</th></tr></thead>
                <tbody>
                    <tr><td>Dasar masalah</td><td>{{ $prog['dasar_masalah'] }}</td></tr>
                    <tr><td>Tujuan</td><td>{{ $prog['tujuan'] }}</td></tr>
                    <tr><td>Sasaran</td><td>{{ $prog['sasaran'] }}</td></tr>
                    <tr><td>Waktu</td><td>{{ $prog['waktu'] }}</td></tr>
                    <tr><td>Penanggung jawab</td><td>{{ $prog['penanggung_jawab'] }}</td></tr>
                    <tr><td>Indikator keberhasilan</td><td>{{ $prog['indikator_keberhasilan'] }}</td></tr>
                    <tr><td>Sumber dana</td><td>{{ $prog['sumber_dana'] }}</td></tr>
                </tbody>
            </table>

            @if (!empty($prog['tahapan']))
                <table class="data" style="font-size:7.8pt;">
                    <thead><tr><th class="nowrap" style="width:6%;">No</th><th style="width:54%;">Langkah Kegiatan</th><th style="width:26%;">Bukti</th><th class="nowrap" style="width:14%;">Status</th></tr></thead>
                    <tbody>
                        @foreach ($prog['tahapan'] as $si => $step)
                            <tr>
                                <td class="text-center">{{ $si + 1 }}</td>
                                <td>{{ $step['langkah'] }}</td>
                                <td>{{ $step['bukti'] ?? '' }}</td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if ($pData && !empty($pData['arkas_items']))
                <table class="data" style="font-size:7.8pt;">
                    <thead><tr><th style="width:44%;">Uraian</th><th class="nowrap" style="width:9%;">Vol.</th><th style="width:13%;">Satuan</th><th class="nowrap" style="width:16%;">Harga (Rp)</th><th class="nowrap" style="width:18%;">Jumlah (Rp)</th></tr></thead>
                    <tbody>
                        @foreach ($pData['arkas_items'] as $item)
                            <tr>
                                <td>{{ $item['uraian'] }}</td>
                                <td class="text-center">{{ $fmtQty($item['jumlah']) }}</td>
                                <td class="text-center">{{ $item['satuan'] }}</td>
                                <td class="text-right">{{ number_format($item['harga_satuan'], 0, ',', '.') }}</td>
                                <td class="text-right">{{ number_format($item['total'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        <tr class="text-bold">
                            <td colspan="4">Jumlah</td>
                            <td class="text-right">{{ number_format((float)$pData['total_biaya'], 0, ',', '.') }}</td>
                        </tr>
                    </tbody>
                </table>
            @endif

            @if (!empty($prog['risiko_antisipasi']))
                <p class="small muted">Risiko dan antisipasi: {{ $prog['risiko_antisipasi'] }}</p>
            @endif
        </div>
    @endforeach
@endif

@if (in_array($part, ['all', 'rkas'], true))
    <div class="page-break"></div>
    @if ($part === 'rkas')
        <div class="chapter-heading" data-toc-id="bab4">{{ $babLabel }}<br>RANCANGAN RKAS DAN KALENDER KEGIATAN {{ $plan->tahun_perencanaan }}</div>
    @endif

    <h3 data-toc-id="bab4_d">{{ $part === 'rkas' ? 'A.' : 'D.' }} Rancangan RKAS Tahun Anggaran {{ $plan->tahun_perencanaan }}</h3>
    <table class="data" style="font-size:7.5pt;">
        <thead>
            <tr>
                <th class="nowrap" style="width:5%;">No</th>
                <th class="nowrap" style="width:7%;">Kode</th>
                <th style="width:30%;">Uraian Belanja</th>
                <th class="nowrap" style="width:8%;">Vol.</th>
                <th style="width:10%;">Satuan</th>
                <th class="nowrap" style="width:13%;">Harga (Rp)</th>
                <th class="nowrap" style="width:13%;">Jumlah (Rp)</th>
                <th style="width:14%;">Bulan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rkas['items'] ?? [] as $i => $item)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-center">{{ $item['program_kode'] }}</td>
                    <td>{{ $item['uraian'] }}</td>
                    <td class="text-center">{{ $fmtQty($item['jumlah']) }}</td>
                    <td class="text-center">{{ $item['satuan'] }}</td>
                    <td class="text-right">{{ number_format($item['harga_satuan'], 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($item['total'], 0, ',', '.') }}</td>
                    <td>{{ $item['bulan_dianggarkan'] }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="6" class="text-right">TOTAL</td>
                <td class="text-right">{{ number_format((float)$rkas['grand_total'], 0, ',', '.') }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <h3 data-toc-id="bab4_e">{{ $part === 'rkas' ? 'B.' : 'E.' }} Rekapitulasi dan Uji Batas Komponen Dana BOSP</h3>
    <table class="data">
        <thead>
            <tr><th style="width:34%;">Komponen</th><th style="width:22%;">Ketentuan</th><th style="width:18%;">Anggaran (Rp)</th><th style="width:12%;">Persentase</th><th style="width:14%;">Hasil</th></tr>
        </thead>
        <tbody>
            @foreach ($rkas['uji_batas_komponen'] ?? [] as $u)
                <tr>
                    <td>{{ $u['komponen'] }}</td>
                    <td>{{ $u['ketentuan'] }}</td>
                    <td class="text-right">{{ number_format((float)$u['anggaran'], 0, ',', '.') }}</td>
                    <td class="text-center">{{ number_format((float)$u['persentase'], 1, ',', '.') }}%</td>
                    <td class="text-center text-bold">{{ $u['hasil'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3 data-toc-id="bab4_f">{{ $part === 'rkas' ? 'C.' : 'F.' }} Perkiraan Kebutuhan Kas per Bulan (Rp)</h3>
    <table class="data" style="font-size:6.8pt;">
        <thead>
            <tr>
                @for ($m = 1; $m <= 12; $m++)
                    <th>{{ $monthLabels[$m] }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            <tr>
                @for ($m = 1; $m <= 12; $m++)
                    <td class="text-right">{{ number_format((float)($rkas['monthly_cash'][$m] ?? 0), 0, ',', '.') }}</td>
                @endfor
            </tr>
        </tbody>
    </table>

    <h3 data-toc-id="bab4_g">{{ $part === 'rkas' ? 'D.' : 'G.' }} Kalender Kegiatan RKTS/RKT {{ $plan->tahun_perencanaan }}</h3>
    <table class="data" style="font-size:7pt;">
        <thead>
            <tr>
                <th style="width:7%;">Kode</th>
                <th style="width:33%;">Program</th>
                @for ($m = 1; $m <= 12; $m++)
                    <th style="width:5%;">{{ $monthLabels[$m] }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @foreach ($rkas['calendar_rows'] ?? [] as $row)
                <tr>
                    <td class="text-center">{{ $row['kode'] }}</td>
                    <td>{{ $row['nama'] }}</td>
                    @for ($m = 1; $m <= 12; $m++)
                        <td class="text-center">{{ in_array($m, $row['months'], true) ? '●' : '' }}</td>
                    @endfor
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
