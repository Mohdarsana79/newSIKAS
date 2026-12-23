<div class="page-break"></div>
<div class="chapter-heading" data-toc-id="bab1">BAB I<br>PENDAHULUAN</div>

<h3 data-toc-id="bab1_a">A. Latar Belakang</h3>
@foreach ($intro['latar_belakang'] ?? [] as $para)
    <p class="indent">{{ $para }}</p>
@endforeach

<h3 data-toc-id="bab1_b">B. Dasar Hukum</h3>
<ol>
    @foreach ($intro['dasar_hukum'] ?? [] as $item)
        <li>{{ $item }}</li>
    @endforeach
</ol>

<h3 data-toc-id="bab1_c">C. Tujuan</h3>
<ol>
    @foreach ($intro['tujuan_pbd'] ?? [] as $item)
        <li>{{ $item }}</li>
    @endforeach
</ol>

<h3 data-toc-id="bab1_d">D. Manfaat</h3>
<ul>
    @foreach ($intro['manfaat_pbd'] ?? [] as $item)
        <li>{{ $item }}</li>
    @endforeach
</ul>

<h3 data-toc-id="bab1_e">E. Metode dan Sumber Data</h3>
<table class="data">
    <thead>
        <tr><th style="width:5%;">No</th><th style="width:35%;">Sumber</th><th style="width:60%;">Isi yang digunakan</th></tr>
    </thead>
    <tbody>
        <tr><td class="text-center">1</td><td>Unduhan Rapor Pendidikan {{ $plan->tahun_rapor }}</td><td>Capaian indikator, rekomendasi prioritas dan keseluruhan, lembar kerja RKJP &amp; ARKAS</td></tr>
        <tr><td class="text-center">2</td><td>{{ $school['source'] === 'dapodik' ? 'Profil Satuan Pendidikan (Dapodik)'.($school['downloaded_at'] ? ', '.$school['downloaded_at'] : '') : 'Profil Sekolah & Referensi SIKAS' }}</td><td>Identitas, PTK, murid, rombongan belajar, sarana, prasarana, sanitasi</td></tr>
        <tr><td class="text-center">3</td><td>Refleksi warga sekolah</td><td>Dilengkapi pada rapat PBD (format pada Lampiran)</td></tr>
    </tbody>
</table>

<h3 data-toc-id="bab1_f">F. Profil Singkat Satuan Pendidikan</h3>
<table class="data">
    <thead>
        <tr><th style="width:32%;">Komponen</th><th style="width:68%;">Keterangan</th></tr>
    </thead>
    <tbody>
        <tr><td>Nama sekolah</td><td>{{ $school['nama_sekolah'] }}</td></tr>
        <tr><td>NPSN / Jenjang / Status</td><td>{{ $school['npsn'] }} / {{ $school['jenjang'] }} / {{ $school['status'] }}</td></tr>
        <tr><td>Alamat</td><td>{{ $school['alamat_lengkap'] }}</td></tr>
        @if (!empty($school['lintang']) || !empty($school['bujur']))
            <tr><td>Koordinat</td><td>{{ $school['lintang'] }} (lintang); {{ $school['bujur'] }} (bujur)</td></tr>
        @endif
        <tr><td>Kepala sekolah</td><td>{{ $school['kepala_sekolah_nama'] ?: '-' }}</td></tr>
        <tr><td>Kurikulum</td><td>{{ $school['kurikulum'] ?: 'Kurikulum Merdeka' }}</td></tr>
        <tr><td>Listrik / Daya</td><td>{{ $school['periodik']['sumber_listrik'] ?? '-' }} / {{ $school['periodik']['daya_listrik'] ?? '-' }} watt</td></tr>
        <tr><td>Sumber air</td><td>{{ $school['sanitasi']['sumber_air'] ?? '-' }}</td></tr>
        <tr><td>Kontak</td><td>{{ $school['kontak']['nomor_telepon'] ?? '-' }}; {{ $school['kontak']['email'] ?? '-' }}</td></tr>
    </tbody>
</table>

@if (!empty($school['murid_per_tingkat']))
    <h3>Jumlah Murid per Tingkat</h3>
    <table class="data">
        <thead>
            <tr><th>Tingkat</th><th style="width:10%;">L</th><th style="width:10%;">P</th><th style="width:12%;">Total</th><th style="width:40%;">Wali Kelas</th></tr>
        </thead>
        <tbody>
            @php $tl = 0; $tp = 0; $ta = 0; @endphp
            @foreach ($school['murid_per_tingkat'] as $row)
                @php $tl += (int)$row['l']; $tp += (int)$row['p']; $ta += (int)$row['total']; @endphp
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="text-center">{{ $row['l'] }}</td>
                    <td class="text-center">{{ $row['p'] }}</td>
                    <td class="text-center">{{ $row['total'] }}</td>
                    <td>{{ $row['wali_kelas'] ?? '-' }}</td>
                </tr>
            @endforeach
            <tr class="text-bold">
                <td>Total</td>
                <td class="text-center">{{ $tl }}</td>
                <td class="text-center">{{ $tp }}</td>
                <td class="text-center">{{ $ta }}</td>
                <td>-</td>
            </tr>
        </tbody>
    </table>
@endif

@if (!empty($school['ptk']))
    <h3>Daftar Pendidik dan Tenaga Kependidikan (PTK)</h3>
    <table class="data" style="font-size:8pt;">
        <thead>
            <tr><th style="width:5%;">No</th><th style="width:26%;">Nama</th><th style="width:13%;">Status</th><th style="width:13%;">Jenis PTK</th><th style="width:19%;">Pendidikan</th><th style="width:24%;">Mengajar</th></tr>
        </thead>
        <tbody>
            @foreach ($school['ptk'] as $i => $p)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $p['nama_lengkap'] ?: $p['nama'] }}</td>
                    <td>{{ $p['status_kepegawaian'] ?: '-' }}</td>
                    <td>{{ $p['jenis_ptk'] ?: '-' }}</td>
                    <td>{{ trim(($p['jenjang'] ?? '').' '.($p['jurusan'] ?? '')) }}</td>
                    <td>{{ $p['mengajar'] ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@php
    $groups = $school['prasarana_groups'] ?? [];
@endphp
@if (array_filter($groups) !== [])
    <h3>Ringkasan Prasarana Sekolah</h3>
    <table class="data">
        <thead>
            <tr><th style="width:24%;">Kelompok</th><th style="width:76%;">Ruang / Prasarana</th></tr>
        </thead>
        <tbody>
            @foreach (['pembelajaran' => 'Pembelajaran', 'pengelolaan' => 'Pengelolaan', 'penunjang' => 'Penunjang', 'sanitasi' => 'Sanitasi', 'lainnya' => 'Lainnya'] as $gk => $gl)
                @if (!empty($groups[$gk]))
                    <tr><td class="text-bold">{{ $gl }}</td><td>{{ implode(', ', $groups[$gk]) }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>
@endif

@php
    $notes = $intro['catatan_validasi_dapodik'] ?? $school['validation_notes'] ?? [];
@endphp
@if (!empty($notes))
    <div class="validation-box">
        <p class="text-bold" style="margin-bottom:3px;color:#92400E;">Catatan Validasi Data Dapodik:</p>
        <ul style="margin-bottom:0;color:#78350F;">
            @foreach ($notes as $note)
                <li>{{ $note }}</li>
            @endforeach
        </ul>
    </div>
@endif
