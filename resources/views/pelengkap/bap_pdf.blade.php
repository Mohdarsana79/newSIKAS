<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Berita Acara Pembayaran (BAP)</title>
    <style>
        @page {
            margin: 1.5cm 2cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: {{ $fontSize ?? '11pt' }};
            line-height: 1.35;
            margin: 0;
            padding: 0;
            color: #111827;
        }

        .title {
            text-align: center;
            font-weight: bold;
            font-size: 1.18em;
            text-decoration: underline;
            margin-top: 4px;
            margin-bottom: 2px;
            text-transform: uppercase;
        }

        .subtitle {
            text-align: center;
            margin-bottom: 14px;
        }

        .paragraph {
            text-align: justify;
            margin: 0 0 10px 0;
        }

        .party-table {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 4px 0;
        }

        .party-table td {
            vertical-align: top;
            padding: 2px 0;
        }

        .party-num {
            width: 24px;
        }

        .party-label {
            width: 105px;
        }

        .party-sep {
            width: 16px;
            text-align: center;
        }

        .party-close {
            margin: 4px 0 10px 0;
        }

        .basis-list {
            margin: 4px 0 10px 0;
            padding-left: 22px;
        }

        .basis-list li {
            text-align: justify;
            margin-bottom: 6px;
        }

        .nominal-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 14px 28px;
        }

        .nominal-table td {
            vertical-align: top;
            padding: 2px 0;
        }

        .nominal-label {
            width: 130px;
        }

        .nominal-sep {
            width: 16px;
            text-align: center;
        }

        .closing {
            margin: 10px 0 22px 0;
            text-align: justify;
        }

        .signature-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-top: 10px;
            page-break-inside: avoid;
        }

        .signature-table td {
            vertical-align: top;
        }

        .signature-col-left {
            width: 38%;
            padding-right: 12px;
        }

        .signature-col-spacer {
            width: 28%;
        }

        .signature-col-right {
            width: 34%;
        }

        .sig-space {
            height: 62px;
        }

        .sig-name {
            font-weight: bold;
            text-decoration: underline;
        }

        .page-break {
            page-break-before: always;
        }

        .photo-grid-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 10px;
            margin-top: 8px;
        }

        .photo-grid-table tr {
            page-break-inside: avoid;
        }

        .photo-cell {
            width: 50%;
            border: 1px solid #cbd5e1;
            padding: 8px;
            text-align: center;
            vertical-align: top;
            background-color: #f8fafc;
        }

        .photo-cell img {
            max-width: 100%;
            max-height: 185px;
            width: auto;
            height: auto;
            display: block;
            margin: 0 auto 6px auto;
        }

        .photo-caption {
            font-size: 0.88em;
            color: #334155;
            font-weight: bold;
            margin-top: 4px;
        }
    </style>
</head>

<body>
    @include('partials.doc_kop_surat', [
        'docKey' => 'pelengkap_bap',
        'sekolah' => $sekolah,
    ])

    <div class="title">BERITA ACARA PEMBAYARAN</div>
    <div class="subtitle">Nomor : {{ $bap->nomor_bap ?: '-' }}</div>

    <p class="paragraph">
        Pada hari ini <strong>{{ $hariBap }}</strong> tanggal <strong>{{ $tanggalTerbilang }}</strong> bulan <strong>{{ $bulanBap }}</strong> tahun <strong>{{ $tahunTerbilang }}</strong>, yang bertanda tangan di bawah ini masing-masing :
    </p>

    {{-- PIHAK PERTAMA --}}
    <table class="party-table">
        <tr>
            <td class="party-num">1.</td>
            <td class="party-label">Nama</td>
            <td class="party-sep">:</td>
            <td>{{ $bap->pihak_pertama_nama ?: '-' }}</td>
        </tr>
        <tr>
            <td class="party-num"></td>
            <td class="party-label">{{ $labelIdPihakPertama }}</td>
            <td class="party-sep">:</td>
            <td>{{ $bap->pihak_pertama_nip ?: '-' }}</td>
        </tr>
        <tr>
            <td class="party-num"></td>
            <td class="party-label">Jabatan</td>
            <td class="party-sep">:</td>
            <td>{{ $bap->pihak_pertama_jabatan ?: 'Kepala Sekolah' }}</td>
        </tr>
        <tr>
            <td class="party-num"></td>
            <td class="party-label">Alamat</td>
            <td class="party-sep">:</td>
            <td>{{ $bap->pihak_pertama_alamat ?: '-' }}</td>
        </tr>
    </table>
    <p class="party-close">Yang selanjutnya disebut sebagai <strong>PIHAK PERTAMA</strong></p>

    {{-- PIHAK KEDUA --}}
    @php
        $jabatanPihakKedua = trim((string) ($bap->pihak_kedua_jabatan ?? ''));
        $instansiPihakKedua = trim((string) ($bap->pihak_kedua_instansi ?? ''));
        if ($jabatanPihakKedua !== '' && $instansiPihakKedua !== '' && ! str_contains(strtolower($jabatanPihakKedua), strtolower($instansiPihakKedua))) {
            $jabatanLengkapKedua = $jabatanPihakKedua.' '.$instansiPihakKedua;
        } else {
            $jabatanLengkapKedua = $jabatanPihakKedua ?: ($instansiPihakKedua ?: '-');
        }
    @endphp
    <table class="party-table">
        <tr>
            <td class="party-num">2.</td>
            <td class="party-label">Nama</td>
            <td class="party-sep">:</td>
            <td>{{ $bap->pihak_kedua_nama ?: '-' }}</td>
        </tr>
        <tr>
            <td class="party-num"></td>
            <td class="party-label">Jabatan</td>
            <td class="party-sep">:</td>
            <td>{{ $jabatanLengkapKedua }}</td>
        </tr>
        <tr>
            <td class="party-num"></td>
            <td class="party-label">Alamat</td>
            <td class="party-sep">:</td>
            <td>{{ $bap->pihak_kedua_alamat ?: '-' }}</td>
        </tr>
    </table>
    <p class="party-close">Yang selanjutnya disebut sebagai <strong>PIHAK KEDUA</strong></p>

    {{-- BERDASARKAN --}}
    <p style="margin: 6px 0 2px 0;">Berdasarkan :</p>
    <ol class="basis-list">
        <li>
            Sehubungan dengan Surat Pemesanan Barang / Jasa dengan Surat Pemesanan Nomor Order
            <strong>{{ $bap->nomor_sp ?: '-' }}</strong>, Tanggal {{ $tanggalSpFormatted }}, untuk pekerjaan,
            {{ $bap->uraian_pekerjaan ?: '-' }}
        </li>
        <li>
            Sesuai dengan Berita acara Pemeriksaan hasil Pekerjaan Nomor :
            <strong>{{ $bap->nomor_pemeriksaan ?: '-' }}</strong> Tanggal {{ $tanggalPemeriksaanFormatted }}
            Bahwa pekerjaan telah mencapai {{ $bap->persentase_pekerjaan ?: '100%' }} maka PIHAK KEDUA berhak menerima
            pembayaran dari pihak Pertama {{ $namaSekolahLengkap }}, untuk {{ $bap->nama_kegiatan ?: 'Kegiatan Biaya Operasional Sekolah' }}
        </li>
    </ol>

    <p style="margin: 6px 0 4px 0;">
        Maka <strong>PIHAK KEDUA</strong> berhak menerima pembayaran sebesar :
    </p>

    <table class="nominal-table">
        <tr>
            <td class="nominal-label">Nominal</td>
            <td class="nominal-sep">:</td>
            <td><strong>Rp &nbsp;&nbsp;&nbsp;&nbsp;&nbsp; {{ number_format($nominal, 0, ',', '.') }}</strong></td>
        </tr>
        <tr>
            <td class="nominal-label">Terbilang</td>
            <td class="nominal-sep">:</td>
            <td><strong><em>( {{ $terbilangText }} )</em></strong></td>
        </tr>
    </table>

    <p class="closing">
        Demikian Berita Acara Pembayaran ini dibuat untuk dipergunakan sebagaimana mestinya.
    </p>

    <table class="signature-table">
        <tr>
            <td class="signature-col-left">
                <div>PIHAK PERTAMA,</div>
                <div>Selaku Kuasa Pengguna Anggaran</div>
                <div>Kepala Sekolah</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $bap->pihak_pertama_nama ?: '-' }}</div>
            </td>
            <td class="signature-col-spacer"></td>
            <td class="signature-col-right">
                <div>PIHAK KEDUA,</div>
                <div>Yang Menerima</div>
                <div>{{ $bap->pihak_kedua_instansi ?: '-' }}</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $bap->pihak_kedua_nama ?: '-' }}</div>
                @if (! empty($bap->pihak_kedua_jabatan))
                    <div>{{ $bap->pihak_kedua_jabatan }}</div>
                @endif
            </td>
        </tr>
    </table>

    @if (($bap->tampilkan_foto_pdf ?? true) && ! empty($fotoDataUris))
        @php
            $fotoPages = array_chunk($fotoDataUris, 4);
            $totalFotoPages = count($fotoPages);
        @endphp

        @foreach ($fotoPages as $pageIdx => $pageFotos)
            <div class="page-break"></div>

            @include('partials.doc_kop_surat', [
                'docKey' => 'pelengkap_bap',
                'sekolah' => $sekolah,
            ])

            <div class="title">LAMPIRAN DOKUMENTASI PEMBAYARAN</div>
            <div class="subtitle">
                Berita Acara Pembayaran Nomor : {{ $bap->nomor_bap ?: '-' }}
                @if (! empty($bap->uraian_pekerjaan))
                    <br><span style="font-size: 0.9em;">Pekerjaan: {{ $bap->uraian_pekerjaan }} (Rp {{ number_format($nominal, 0, ',', '.') }})</span>
                @endif
                @if ($totalFotoPages > 1)
                    <br><span style="font-size: 0.85em; color: #475569;">Halaman Lampiran {{ $pageIdx + 1 }} dari {{ $totalFotoPages }}</span>
                @endif
            </div>

            <table class="photo-grid-table">
                @foreach (array_chunk($pageFotos, 2) as $rowFotos)
                    <tr>
                        @foreach ($rowFotos as $foto)
                            <td class="photo-cell">
                                <img src="{{ $foto['data_uri'] }}" alt="Foto Dokumentasi Pembayaran">
                                @if (! empty($foto['caption']))
                                    <div class="photo-caption">{{ $foto['caption'] }}</div>
                                @endif
                            </td>
                        @endforeach
                        @if (count($rowFotos) === 1)
                            <td style="width: 50%; border: none;"></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        @endforeach
    @endif
</body>

</html>
