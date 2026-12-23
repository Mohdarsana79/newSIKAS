<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Stiker Label QR Inventaris Sarpras</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        body { font-family: Arial, Helvetica, sans-serif; margin: 0; padding: 0; color: #0F172A; }
        table.grid { width: 100%; border-collapse: separate; border-spacing: 3mm; }
        table.grid td.sticker {
            width: 33.33%;
            height: 31mm;
            border: 0.8pt dashed #64748B;
            padding: 2mm;
            vertical-align: middle;
            background: #FFFFFF;
        }
        table.grid td.empty {
            width: 33.33%;
            height: 31mm;
            border: none;
        }
        table.inner { width: 100%; border-collapse: collapse; }
        table.inner td { border: none; padding: 0; vertical-align: middle; }
        .qr-cell { width: 20mm; text-align: center; }
        .qr-cell img { width: 19mm; height: 19mm; display: block; }
        .info-cell { padding-left: 2mm; font-size: 6.5pt; line-height: 1.28; }
        .school { font-size: 6pt; font-weight: bold; color: #0F294A; text-transform: uppercase; border-bottom: 0.6pt solid #0F294A; padding-bottom: 1px; margin-bottom: 2px; }
        .code { font-size: 7pt; font-weight: bold; color: #1D4ED8; }
        .name { font-size: 7pt; font-weight: bold; color: #0F172A; }
        .meta { font-size: 5.8pt; color: #475569; }
    </style>
</head>
<body>
    @php
        $chunks = array_chunk($labels, 3);
        $schoolName = $sekolah?->nama_sekolah ?? 'INVENTARIS SEKOLAH';
    @endphp
    <table class="grid">
        @forelse ($chunks as $row)
            <tr>
                @for ($c = 0; $c < 3; $c++)
                    @if (isset($row[$c]))
                        @php $lbl = $row[$c]; @endphp
                        <td class="sticker">
                            <table class="inner">
                                <tr>
                                    <td class="qr-cell">
                                        <img src="{{ $lbl['qr_data_uri'] }}" alt="QR">
                                    </td>
                                    <td class="info-cell">
                                        <div class="school">{{ \Illuminate\Support\Str::limit($schoolName, 28) }}</div>
                                        <div class="code">{{ $lbl['kode_barang'] }} / {{ $lbl['register_label'] }}</div>
                                        <div class="name">{{ \Illuminate\Support\Str::limit($lbl['nama_barang'], 32) }}</div>
                                        <div class="meta">{{ \Illuminate\Support\Str::limit($lbl['ruangan_nama'], 26) }}</div>
                                        <div class="meta">Thn: {{ $lbl['tahun_perolehan'] }}</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    @else
                        <td class="empty"></td>
                    @endif
                @endfor
            </tr>
        @empty
            <tr>
                <td colspan="3" style="text-align:center;padding:24px;font-size:10pt;color:#64748B;">
                    Tidak ada barang yang dipilih untuk dicetak stiker QR.
                </td>
            </tr>
        @endforelse
    </table>
</body>
</html>
