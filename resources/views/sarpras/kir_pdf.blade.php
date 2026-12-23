<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>KIR – {{ $ruangan->nama_ruangan }}</title>
    <style>
        @page { size: A4 landscape; margin: 1.2cm 1.1cm 1.2cm 1.1cm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5pt; color: #0F172A; margin: 0; padding: 0; }
        .doc-title { text-align: center; font-size: 13pt; font-weight: bold; color: #0F294A; margin: 6px 0 10px 0; text-transform: uppercase; letter-spacing: 0.4px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.5pt; }
        .meta td { border: none; padding: 2px 4px; vertical-align: top; }
        table.data { width: 100%; border-collapse: collapse; font-size: 7.5pt; }
        table.data th, table.data td { border: 0.6pt solid #475569; padding: 4px 4px; vertical-align: middle; }
        table.data th { background: #DCE6F1; color: #0F294A; font-weight: bold; text-align: center; }
        table.data tbody tr:nth-child(even) { background: #F8FAFC; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .tot td { background: #E2E8F0; font-weight: bold; color: #0F294A; }
        .sig { width: 100%; border-collapse: collapse; margin-top: 22px; page-break-inside: avoid; }
        .sig td { width: 50%; text-align: center; vertical-align: top; border: none; font-size: 8.8pt; }
        .sig-space { height: 48px; }
        .sig-name { font-weight: bold; text-decoration: underline; }
    </style>
</head>
<body>
    @if (!empty($sekolah))
        @include('partials.doc_kop_surat', ['sekolah' => $sekolah, 'docKey' => 'sarpras_kir', 'forceShow' => true])
    @endif

    <div class="doc-title">KARTU INVENTARIS RUANGAN (KIR)</div>

    @php
        $pjNama = $ruangan->penanggung_jawab_nama ?: ($ruangan->penanggungJawabPtk?->nama ?: ($sekolah?->pengurus_barang_nama ?: null));
        $usingFallbackPengurus = empty($ruangan->penanggung_jawab_nama) && empty($ruangan->penanggungJawabPtk?->nama) && !empty($sekolah?->pengurus_barang_nama);
    @endphp

    <table class="meta">
        <tr>
            <td style="width:14%;">Nama Sekolah</td><td style="width:2%;">:</td><td style="width:34%;"><strong>{{ $sekolah?->nama_sekolah ?? '-' }}</strong></td>
            <td style="width:15%;">Nama Ruangan</td><td style="width:2%;">:</td><td style="width:33%;"><strong>{{ $ruangan->nama_ruangan }}</strong></td>
        </tr>
        <tr>
            <td>NPSN</td><td>:</td><td>{{ $sekolah?->npsn ?? '-' }}</td>
            <td>Kode Ruangan</td><td>:</td><td>{{ $ruangan->kode_ruangan }}</td>
        </tr>
        <tr>
            <td>Alamat</td><td>:</td><td>{{ $sekolah?->alamat ?? '-' }}</td>
            <td>Penanggung Jawab</td><td>:</td><td>{{ $pjNama ?? '-' }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th rowspan="2" style="width:3%;">No</th>
                <th rowspan="2" style="width:16%;">Jenis / Nama Barang</th>
                <th rowspan="2" style="width:9%;">Merk / Model</th>
                <th rowspan="2" style="width:8%;">No. Seri Pabrik</th>
                <th rowspan="2" style="width:6%;">Ukuran</th>
                <th rowspan="2" style="width:6%;">Bahan</th>
                <th rowspan="2" style="width:5%;">Tahun</th>
                <th rowspan="2" style="width:9%;">No. Kode Barang</th>
                <th rowspan="2" style="width:10%;">Jumlah / Register</th>
                <th rowspan="2" style="width:9%;">Harga Perolehan (Rp)</th>
                <th colspan="3" style="width:9%;">Keadaan Barang</th>
                <th rowspan="2" style="width:10%;">Keterangan</th>
            </tr>
            <tr>
                <th style="width:3%;">B</th>
                <th style="width:3%;">KB</th>
                <th style="width:3%;">RB</th>
            </tr>
        </thead>
        <tbody>
            @php $tQty = 0; $tHarga = 0; $tB = 0; $tRr = 0; $tRb = 0; @endphp
            @forelse ($barangs as $i => $b)
                @php
                    $tQty += (int) $b->jumlah_total;
                    $tHarga += (float) $b->total_harga;
                    $tB += (int) $b->jumlah_baik;
                    $tRr += (int) $b->jumlah_rusak_ringan;
                    $tRb += (int) $b->jumlah_rusak_berat;
                @endphp
                <tr>
                    <td class="tc">{{ $i + 1 }}</td>
                    <td>{{ $b->nama_barang }}</td>
                    <td>{{ $b->merk_model ?: '-' }}</td>
                    <td class="tc">{{ $b->no_seri_pabrik ?: '-' }}</td>
                    <td class="tc">{{ $b->ukuran ?: '-' }}</td>
                    <td class="tc">{{ $b->bahan ?: '-' }}</td>
                    <td class="tc">{{ $b->tahun_perolehan }}</td>
                    <td class="tc">{{ $b->kode_barang }}</td>
                    <td class="tc">{{ $b->jumlah_total }} ({{ $b->registerLabel() }})</td>
                    <td class="tr">{{ number_format((float) $b->total_harga, 0, ',', '.') }}</td>
                    <td class="tc">{{ $b->jumlah_baik }}</td>
                    <td class="tc">{{ $b->jumlah_rusak_ringan }}</td>
                    <td class="tc">{{ $b->jumlah_rusak_berat }}</td>
                    <td>{{ $b->keterangan ?: '' }}</td>
                </tr>
            @empty
                <tr><td colspan="14" class="tc" style="padding:14px;color:#64748B;">Belum ada barang inventaris aktif di ruangan ini.</td></tr>
            @endforelse
            <tr class="tot">
                <td colspan="8" class="tr">TOTAL</td>
                <td class="tc">{{ $tQty }} unit</td>
                <td class="tr">{{ number_format($tHarga, 0, ',', '.') }}</td>
                <td class="tc">{{ $tB }}</td>
                <td class="tc">{{ $tRr }}</td>
                <td class="tc">{{ $tRb }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <table class="sig">
        <tr>
            <td>
                Mengetahui,<br>Kepala Sekolah
                <div class="sig-space"></div>
                <span class="sig-name">{{ $penganggaran?->kepala_sekolah ?: '(........................................)' }}</span><br>
                @if (!empty($penganggaran?->nip_kepala_sekolah))
                    {{ $penganggaran->jenis_nip_kepala_sekolah ?: 'NIP' }} {{ $penganggaran->nip_kepala_sekolah }}
                @endif
            </td>
            <td>
                {{ $sekolah?->kecamatan ? preg_replace('/^Kec\.\s*/i', '', $sekolah->kecamatan) : '........................' }}, {{ now()->translatedFormat('d F Y') }}<br>
                {{ $usingFallbackPengurus ? ($sekolah->pengurus_barang_jabatan ?: 'Pengurus Barang') : 'Penanggung Jawab Ruangan / Pengurus Barang' }}
                <div class="sig-space"></div>
                <span class="sig-name">{{ $pjNama ?? '(........................................)' }}</span><br>
                @if (!empty($ruangan->penanggung_jawab_nip))
                    NIP {{ $ruangan->penanggung_jawab_nip }}
                @elseif (!empty($ruangan->penanggungJawabPtk?->nuptk))
                    NUPTK {{ $ruangan->penanggungJawabPtk->nuptk }}
                @elseif ($usingFallbackPengurus && !empty($sekolah?->pengurus_barang_nip))
                    {{ $sekolah->pengurus_barang_jenis_id ?: 'NIP' }} {{ $sekolah->pengurus_barang_nip }}
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
