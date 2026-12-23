@php
    $fmtQty = static fn ($val) => floor((float)$val) == (float)$val
        ? number_format((float)$val, 0, ',', '.')
        : rtrim(rtrim(number_format((float)$val, 2, ',', '.'), '0'), ',');
@endphp

@if (!empty($lampiranConfig['lampiran_1']))
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="lampiran_1">LAMPIRAN 1<br>DATA LENGKAP RAPOR PENDIDIKAN {{ $plan->tahun_rapor }}</div>
    <table class="data" style="font-size:7pt;">
        <thead>
            <tr>
                <th style="width:9%;">Kode</th>
                <th style="width:37%;">Indikator / Subindikator</th>
                <th style="width:12%;">Capaian</th>
                <th style="width:10%;">{{ $plan->tahun_rapor }}</th>
                <th style="width:10%;">Lalu</th>
                <th style="width:22%;">Perubahan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rapor['all_indicators'] ?? [] as $ind)
                <tr>
                    <td class="text-center">{{ $ind['kode_indikator'] ?? '-' }}</td>
                    <td>{{ $ind['nama_indikator'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['capaian_label'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['skor_sekarang'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['skor_tahun_lalu'] ?? '-' }}</td>
                    <td class="text-center">{{ $ind['perubahan_skor_label'] ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (!empty($lampiranConfig['lampiran_2']))
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="lampiran_2">LAMPIRAN 2<br>REKOMENDASI KESELURUHAN PBD</div>
    <table class="data" style="font-size:7pt;">
        <thead>
            <tr>
                <th style="width:5%;">No</th>
                <th style="width:21%;">Indikator Prioritas</th>
                <th style="width:8%;">Skor</th>
                <th style="width:22%;">Akar Level 1 / 2</th>
                <th style="width:44%;">Kegiatan Benahi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rapor['all_recommendations'] ?? [] as $i => $rec)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $rec['identifikasi_nama'] ?? '-' }}</td>
                    <td class="text-center">{{ $rec['skor'] ?? '-' }}</td>
                    <td>{{ $rec['akar_masalah_l1'] ?? '-' }} / {{ $rec['akar_masalah_l2'] ?? '-' }}</td>
                    <td>{{ $rec['kegiatan_benahi'] ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (!empty($lampiranConfig['lampiran_3']))
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="lampiran_3">LAMPIRAN 3<br>LEMBAR KERJA RKJP</div>
    <table class="data" style="font-size:7.5pt;">
        <thead>
            <tr>
                <th style="width:5%;">No</th>
                <th style="width:20%;">Identifikasi</th>
                <th style="width:19%;">Akar Masalah</th>
                <th style="width:22%;">Kegiatan Benahi</th>
                <th style="width:26%;">Penjelasan Implementasi</th>
                <th style="width:8%;">Biaya?</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($plan->rkjpItems as $i => $item)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $item->identifikasi }}</td>
                    <td>{{ $item->akar_masalah }}</td>
                    <td>{{ $item->kegiatan_benahi }}</td>
                    <td>{{ $item->penjelasan_implementasi }}</td>
                    <td class="text-center">{{ $item->butuh_biaya ? 'Ya' : 'Tidak' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (!empty($lampiranConfig['lampiran_4']))
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="lampiran_4">LAMPIRAN 4<br>LEMBAR KERJA RANCANGAN ARKAS</div>
    <table class="data" style="font-size:7pt;">
        <thead>
            <tr>
                <th style="width:5%;">No</th>
                <th style="width:22%;">Kegiatan Benahi</th>
                <th style="width:22%;">Kegiatan ARKAS</th>
                <th style="width:22%;">Uraian Belanja</th>
                <th style="width:10%;">Bulan</th>
                <th style="width:6%;">Vol</th>
                <th style="width:13%;">Total (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rkas['items'] ?? [] as $i => $item)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $item['kegiatan_benahi'] }}</td>
                    <td>{{ $item['kegiatan_arkas'] }}</td>
                    <td>{{ $item['uraian'] }}</td>
                    <td>{{ $item['bulan_dianggarkan'] }}</td>
                    <td class="text-center">{{ $fmtQty($item['jumlah']) }}</td>
                    <td class="text-right">{{ number_format($item['total'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="text-bold">
                <td colspan="6" class="text-right">TOTAL</td>
                <td class="text-right">{{ number_format((float)$rkas['grand_total'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>
@endif

@if (!empty($lampiranConfig['lampiran_5']))
    <div class="page-break"></div>
    <div class="chapter-heading" data-toc-id="lampiran_5">LAMPIRAN 5<br>INSTRUMEN REFLEKSI DAN PENGUMPULAN DATA</div>
    <h3 data-toc-id="lampiran_5_a">A. Angket Refleksi Murid (Anonim)</h3>
    <table class="data">
        <thead><tr><th style="width:6%;">No</th><th style="width:66%;">Pernyataan</th><th style="width:7%;">1</th><th style="width:7%;">2</th><th style="width:7%;">3</th><th style="width:7%;">4</th></tr></thead>
        <tbody>
            @foreach (['Saya merasa aman berada di sekolah.','Saya tahu kepada siapa melapor bila ada yang mengganggu saya.','Guru mendengarkan pendapat saya.','Aturan kelas jelas dan diterapkan adil.','Saya berani bertanya saat belum mengerti.','Matematika dikaitkan dengan kehidupan sehari-hari.','Saya membaca buku selain buku pelajaran.','Teman berbeda agama/budaya dihargai.','Laki-laki dan perempuan mendapat kesempatan sama.','Saya tahu jalur evakuasi bencana.'] as $idx => $stmt)
                <tr><td class="text-center">{{ $idx + 1 }}</td><td>{{ $stmt }}</td><td></td><td></td><td></td><td></td></tr>
            @endforeach
        </tbody>
    </table>

    <h3 data-toc-id="lampiran_5_b">B. Angket Refleksi Pendidik</h3>
    <table class="data">
        <thead><tr><th style="width:6%;">No</th><th style="width:66%;">Pernyataan</th><th style="width:7%;">1</th><th style="width:7%;">2</th><th style="width:7%;">3</th><th style="width:7%;">4</th></tr></thead>
        <tbody>
            @foreach (['Saya menyusun kesepakatan kelas bersama murid.','Saya menggunakan asesmen awal untuk merancang pembelajaran.','Saya memberi umpan balik yang spesifik.','Saya mengintegrasikan literasi dan numerasi dalam pembelajaran.','Saya melakukan refleksi mengajar secara rutin.','Saya memahami alur penanganan kekerasan.','Saya menghindari hukuman fisik dan mempermalukan murid.'] as $idx => $stmt)
                <tr><td class="text-center">{{ $idx + 1 }}</td><td>{{ $stmt }}</td><td></td><td></td><td></td><td></td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="page-break"></div>
    <h3 data-toc-id="lampiran_5_c">C. Daftar Hadir Rapat Penyusunan PBD</h3>
    <table class="data">
        <thead><tr><th style="width:6%;">No</th><th style="width:40%;">Nama</th><th style="width:28%;">Unsur / Jabatan</th><th style="width:26%;">Tanda Tangan</th></tr></thead>
        <tbody>
            @for ($i = 1; $i <= 15; $i++)
                <tr><td class="text-center">{{ $i }}</td><td style="height:22px;"></td><td></td><td></td></tr>
            @endfor
        </tbody>
    </table>
@endif

@if (!empty($lampiranConfig['lampiran_6']))
    @php
        $pengesahan = $paired['pengesahan'] ?? [];
        $peng = $paired['penganggaran'] ?? [];
    @endphp
    <div class="page-break"></div>
    @if (!empty($useKopSurat) && !empty($sekolah))
        @include('partials.doc_kop_surat', ['sekolah' => $sekolah, 'docKey' => 'pbd_report', 'forceShow' => true])
    @endif
    <div class="chapter-heading" data-toc-id="lampiran_6">LAMPIRAN 6<br>BERITA ACARA PENYUSUNAN PBD</div>
    @if (!empty($pengesahan['tanggal_formatted']))
        <p class="indent">Pada hari ini, {{ $pengesahan['hari'] }} tanggal {{ $pengesahan['tanggal_angka'] }} bulan {{ $pengesahan['bulan'] }} tahun {{ $pengesahan['tahun'] }}, bertempat di {{ $school['nama_sekolah'] }}, telah dilaksanakan Rapat Penyusunan Laporan Perencanaan Berbasis Data (PBD), RKJM, RKTS/RKT, dan Rancangan RKAS Tahun Anggaran {{ $plan->tahun_perencanaan }} yang dihadiri oleh kepala sekolah, pendidik, tenaga kependidikan, serta komite sekolah.</p>
    @else
        <p class="indent">Pada hari ini, .................... tanggal .......... bulan .................... tahun .........., bertempat di {{ $school['nama_sekolah'] }}, telah dilaksanakan Rapat Penyusunan Laporan Perencanaan Berbasis Data (PBD), RKJM, RKTS/RKT, dan Rancangan RKAS Tahun Anggaran {{ $plan->tahun_perencanaan }} yang dihadiri oleh kepala sekolah, pendidik, tenaga kependidikan, serta komite sekolah.</p>
    @endif
    <p class="indent">Demikian berita acara ini dibuat dengan sebenar-benarnya untuk dipergunakan sebagaimana mestinya.</p>
    <table class="sig-table">
        <tr>
            <td>Ketua Komite Sekolah<div class="sig-space"></div><strong>{{ $peng['komite'] ?: '(........................................)' }}</strong></td>
            <td>Kepala Sekolah<div class="sig-space"></div><strong>{{ $peng['kepala_sekolah'] ?: '(........................................)' }}</strong>@if (!empty($peng['nip_kepala_sekolah']))<br>{{ $peng['jenis_nip_kepala_sekolah'] }} {{ $peng['nip_kepala_sekolah'] }}@endif</td>
        </tr>
    </table>
@endif
