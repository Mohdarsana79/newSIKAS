<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pembayaran Rincian Pencairan</title>
    <style>
        @page {
            size: {{ $paper_size ?? 'A4' }} {{ $orientation ?? 'landscape' }};
            margin: 1cm;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: {{ $font_size ?? '9pt' }};
            line-height: 1.3;
            color: #111827;
        }

        .header-table {
            width: 100%;
            margin-bottom: 12px;
            border-collapse: collapse;
            font-weight: bold;
        }

        .header-table td {
            border: none;
            padding: 2px;
            vertical-align: top;
        }

        .w-label {
            width: 130px;
        }

        .w-colon {
            width: 10px;
        }

        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 8.5pt;
        }

        .data-table th,
        .data-table td {
            border: 1px solid #374151;
            padding: 5px 6px;
            vertical-align: middle;
        }

        .data-table th {
            text-align: center;
            font-weight: bold;
            background-color: #d9f99d;
            color: #111827;
        }

        .row-unassigned td {
            background-color: #fef3c7;
        }

        .row-total td {
            background-color: #f3f4f6;
            font-weight: bold;
        }

        .tax-summary {
            margin-top: 10px;
            font-size: 8pt;
            color: #374151;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .font-mono { font-family: monospace; }
        .sub-meta {
            display: block;
            font-size: 7pt;
            color: #4b5563;
            margin-top: 2px;
        }

        .signature-section {
            width: 100%;
            margin-top: 24px;
            page-break-inside: avoid;
        }

        .signature-table {
            width: 100%;
            border: none;
        }

        .signature-table td {
            border: none;
            text-align: center;
            vertical-align: top;
            width: 50%;
        }

        .signature-space {
            height: 65px;
        }
    </style>
</head>
<body>
    @include('partials.doc_kop_surat', ['docKey' => 'rkas_rincian_pencairan', 'sekolah' => $anggaran['sekolah'] ?? null])

    @php
        $tahap = $filters['tahap'] ?? 1;
        $bulan = $filters['bulan'] ?? 'Semua';
        $isPerubahan = ! empty($filters['is_perubahan']);
        $judulSumber = $anggaran['sumber_dana'] ?? 'BOS Reguler';
        $judulJenis = $isPerubahan ? 'RKAS Perubahan' : 'RKAS Awal';
    @endphp

    <table class="header-table">
        <tr>
            <td class="w-label">Program</td>
            <td class="w-colon">:</td>
            <td>{{ strtoupper($judulSumber) }}</td>
        </tr>
        <tr>
            <td class="w-label">Laporan</td>
            <td class="w-colon">:</td>
            <td>Detail Pembayaran Penerima ({{ $judulJenis }}) Tahap {{ $tahap }} {{ $bulan !== 'Semua' ? 'Bulan '.$bulan : '(Semua Bulan)' }} Tahun {{ $anggaran['tahun_anggaran'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="w-label">Nama Satuan</td>
            <td class="w-colon">:</td>
            <td>{{ $anggaran['sekolah']['nama_sekolah'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="w-label">NPSN</td>
            <td class="w-colon">:</td>
            <td>{{ $anggaran['sekolah']['npsn'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="w-label">Kecamatan</td>
            <td class="w-colon">:</td>
            <td>{{ $anggaran['sekolah']['kecamatan'] ?? '-' }}</td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 18%;">Rekening</th>
                <th style="width: 12%;">Bank</th>
                <th style="width: 26%;">Nama Penerima</th>
                <th style="width: 13%;">Penghasilan (Rp)</th>
                <th style="width: 13%;">Pajak (Rp)</th>
                <th style="width: 13%;">Diterima Bersih (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recipients as $index => $recipient)
                <tr class="{{ ! empty($recipient['is_unassigned']) ? 'row-unassigned' : '' }}">
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-center font-mono">{{ $recipient['nomor_rekening'] ?? '-' }}</td>
                    <td class="text-center">{{ $recipient['bank'] ?? '-' }}</td>
                    <td class="text-left">
                        <span class="font-bold">{{ $recipient['nama_penerima'] ?? '-' }}</span>
                        <span class="sub-meta">
                            {{ ($recipient['jabatan'] ?? '-') !== '-' ? $recipient['jabatan'].' • ' : '' }}{{ $recipient['item_count'] ?? 0 }} item
                        </span>
                    </td>
                    <td class="text-right">{{ number_format((float) ($recipient['penghasilan'] ?? 0), 0, ',', '.') }}</td>
                    <td class="text-right">{{ ($recipient['pajak'] ?? 0) > 0 ? number_format((float) $recipient['pajak'], 0, ',', '.') : '-' }}</td>
                    <td class="text-right font-bold">{{ number_format((float) ($recipient['diterima'] ?? 0), 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center" style="padding: 16px;">Tidak ada data detail pembayaran pada filter yang dipilih.</td>
                </tr>
            @endforelse

            <tr class="row-total">
                <td colspan="4" class="text-center">TOTAL KESELURUHAN</td>
                <td class="text-right">{{ number_format((float) ($summary['total_penghasilan'] ?? 0), 0, ',', '.') }}</td>
                <td class="text-right">{{ ($summary['total_pajak'] ?? 0) > 0 ? number_format((float) $summary['total_pajak'], 0, ',', '.') : '-' }}</td>
                <td class="text-right">{{ number_format((float) ($summary['total_diterima'] ?? 0), 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="tax-summary">
        <strong>Rincian Total Pajak:</strong>
        PPN: Rp {{ number_format((float) ($summary['total_ppn'] ?? 0), 0, ',', '.') }} |
        PPh 23: Rp {{ number_format((float) ($summary['total_pph23'] ?? 0), 0, ',', '.') }} |
        PPh 21: Rp {{ number_format((float) ($summary['total_pph21'] ?? 0), 0, ',', '.') }} |
        Jumlah Rekening Aktif: {{ $summary['assigned_recipient_count'] ?? 0 }}
    </div>

    <div class="signature-section">
        <table class="signature-table">
            <tr>
                <td>
                    Mengetahui,<br>
                    Kepala Sekolah
                    <div class="signature-space"></div>
                    <strong><u>{{ $anggaran['kepala_sekolah'] ?? '...........................' }}</u></strong><br>
                    {{ $anggaran['jenis_nip_kepala_sekolah'] ?? 'NIP' }}. {{ $anggaran['nip_kepala_sekolah'] ?? '...........................' }}
                </td>
                <td>
                    {{ $anggaran['sekolah']['kabupaten_kota'] ?? '...........................' }}, {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d F Y') }}<br>
                    Bendahara BOS
                    <div class="signature-space"></div>
                    <strong><u>{{ $anggaran['bendahara'] ?? '...........................' }}</u></strong><br>
                    {{ $anggaran['jenis_nip_bendahara'] ?? 'NIP' }}. {{ $anggaran['nip_bendahara'] ?? '...........................' }}
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
