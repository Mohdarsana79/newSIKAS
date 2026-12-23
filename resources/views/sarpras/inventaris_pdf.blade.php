<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Buku Inventaris Barang Sekolah</title>
    <style>
        @page { size: A4 landscape; margin: 1.2cm 1.0cm 1.2cm 1.0cm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8pt; color: #0F172A; margin: 0; padding: 0; }
        .doc-title { text-align: center; font-size: 12.5pt; font-weight: bold; color: #0F294A; margin: 6px 0 8px 0; text-transform: uppercase; }
        .sub { text-align: center; font-size: 8pt; color: #475569; margin-bottom: 10px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 7.2pt; }
        table.data th, table.data td { border: 0.5pt solid #475569; padding: 3px 4px; vertical-align: middle; }
        table.data th { background: #DCE6F1; color: #0F294A; font-weight: bold; text-align: center; }
        table.data tbody tr:nth-child(even) { background: #F8FAFC; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .tot td { background: #E2E8F0; font-weight: bold; color: #0F294A; }
        .sig { width: 100%; border-collapse: collapse; margin-top: 20px; page-break-inside: avoid; }
        .sig td { width: 50%; text-align: center; border: none; font-size: 8.5pt; }
        .sig-space { height: 46px; }
        .sig-name { font-weight: bold; text-decoration: underline; }
    </style>
</head>
<body>
    @if (!empty($sekolah))
        @include('partials.doc_kop_surat', ['sekolah' => $sekolah, 'docKey' => 'sarpras_inv', 'forceShow' => true])
    @endif

    <div class="doc-title">BUKU INVENTARIS BARANG SEKOLAH</div>
    <div class="sub">{{ $sekolah?->nama_sekolah ?? '' }} &bull; Dicetak: {{ now()->format('d/m/Y H:i') }}</div>

    <table class="data">
        <thead>
            <tr>
                <th style="width:3%;">No</th>
                <th style="width:9%;">Kode Barang</th>
                <th style="width:8%;">Register</th>
                <th style="width:17%;">Nama Barang</th>
                <th style="width:9%;">Kategori KIB</th>
                <th style="width:11%;">Ruangan</th>
                <th style="width:5%;">Tahun</th>
                <th style="width:9%;">Asal</th>
                <th style="width:5%;">Jml</th>
                <th style="width:4%;">B</th>
                <th style="width:4%;">RR</th>
                <th style="width:4%;">RB</th>
                <th style="width:12%;">Total Harga (Rp)</th>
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
                    <td class="tc">{{ $b->kode_barang }}</td>
                    <td class="tc">{{ $b->registerLabel() }}</td>
                    <td>{{ $b->nama_barang }}</td>
                    <td class="tc">{{ strtoupper(str_replace('_', ' ', $b->kategori_kib)) }}</td>
                    <td>{{ $b->ruangan?->nama_ruangan ?? 'Gudang Umum' }}</td>
                    <td class="tc">{{ $b->tahun_perolehan }}</td>
                    <td class="tc">{{ \App\Models\SarprasBarang::ASAL_PEROLEHAN[$b->asal_perolehan] ?? $b->asal_perolehan }}</td>
                    <td class="tc">{{ $b->jumlah_total }}</td>
                    <td class="tc">{{ $b->jumlah_baik }}</td>
                    <td class="tc">{{ $b->jumlah_rusak_ringan }}</td>
                    <td class="tc">{{ $b->jumlah_rusak_berat }}</td>
                    <td class="tr">{{ number_format((float) $b->total_harga, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="13" class="tc" style="padding:12px;">Tidak ada data inventaris yang sesuai filter.</td></tr>
            @endforelse
            <tr class="tot">
                <td colspan="8" class="tr">TOTAL KESELURUHAN</td>
                <td class="tc">{{ $tQty }}</td>
                <td class="tc">{{ $tB }}</td>
                <td class="tc">{{ $tRr }}</td>
                <td class="tc">{{ $tRb }}</td>
                <td class="tr">{{ number_format($tHarga, 0, ',', '.') }}</td>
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
                {{ $sekolah?->pengurus_barang_jabatan ?: 'Pengurus Barang / Operator Sarpras' }}
                <div class="sig-space"></div>
                @if (!empty($sekolah?->pengurus_barang_nama))
                    <span class="sig-name">{{ $sekolah->pengurus_barang_nama }}</span><br>
                    @if (!empty($sekolah->pengurus_barang_nip))
                        {{ $sekolah->pengurus_barang_jenis_id ?: 'NIP' }} {{ $sekolah->pengurus_barang_nip }}
                    @endif
                @else
                    <span class="sig-name">{{ $penganggaran?->bendahara ?: '(........................................)' }}</span><br>
                    @if (!empty($penganggaran?->nip_bendahara))
                        NIP {{ $penganggaran->nip_bendahara }}
                    @endif
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
