<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $arsip->judul ?: 'Arsip Rekening Koran' }}</title>
    <style>
        @page {
            margin: 1cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 0;
            color: #111827;
        }

        .meta-bar {
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 6px;
            margin-bottom: 10px;
            font-size: 9pt;
        }

        .meta-title {
            font-weight: bold;
            font-size: 10.5pt;
        }

        .meta-sub {
            color: #475569;
            margin-top: 2px;
        }

        .img-frame {
            text-align: center;
        }

        .img-frame img {
            max-width: 100%;
            max-height: 25.2cm;
            width: auto;
            height: auto;
        }
    </style>
</head>

<body>
    <div class="meta-bar">
        <div class="meta-title">ARSIP REKENING KORAN: {{ $arsip->judul }}</div>
        <div class="meta-sub">
            @if (! empty($arsip->nama_bank))
                Bank: {{ $arsip->nama_bank }} &nbsp;|&nbsp;
            @endif
            @if (! empty($arsip->nomor_rekening))
                No. Rek: {{ $arsip->nomor_rekening }} &nbsp;|&nbsp;
            @endif
            Tahun Anggaran: {{ $arsip->tahun_anggaran }}
            @if ($periodeDisplay !== '-')
                &nbsp;|&nbsp; Periode: {{ $periodeDisplay }}
            @endif
        </div>
    </div>

    <div class="img-frame">
        <img src="{{ $imageDataUri }}" alt="{{ $arsip->judul }}">
    </div>
</body>

</html>
