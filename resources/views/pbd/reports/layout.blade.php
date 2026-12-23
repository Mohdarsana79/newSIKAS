<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'Laporan PBD')</title>
    <style>
        @if (!empty($arialNarrowFonts['regular']))
        @font-face {
            font-family: 'Arial Narrow';
            src: url('{{ $arialNarrowFonts['regular'] }}') format('truetype');
            font-weight: 400;
            font-style: normal;
        }
        @endif
        @if (!empty($arialNarrowFonts['bold']))
        @font-face {
            font-family: 'Arial Narrow';
            src: url('{{ $arialNarrowFonts['bold'] }}') format('truetype');
            font-weight: 700;
            font-style: normal;
        }
        @endif
        @if (!empty($arialNarrowFonts['italic']))
        @font-face {
            font-family: 'Arial Narrow';
            src: url('{{ $arialNarrowFonts['italic'] }}') format('truetype');
            font-weight: 400;
            font-style: italic;
        }
        @endif
        @if (!empty($arialNarrowFonts['bold_italic']))
        @font-face {
            font-family: 'Arial Narrow';
            src: url('{{ $arialNarrowFonts['bold_italic'] }}') format('truetype');
            font-weight: 700;
            font-style: italic;
        }
        @endif

        @page {
            size: A4 portrait;
            margin: 2.3cm 2cm 2.1cm 2.5cm;
        }

        body {
            font-family: 'Arial Narrow', 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 10.5pt;
            line-height: 1.28;
            color: #0F172A;
            margin: 0;
            padding: 0;
        }

        .running-header {
            position: fixed;
            top: -1.4cm;
            left: 0;
            right: 0;
            height: 0.75cm;
            border-bottom: 0.75pt solid #CBD5E1;
            font-size: 8pt;
            color: #475569;
            padding-bottom: 2px;
            z-index: 1;
        }
        .running-header table {
            width: 100%;
            border-collapse: collapse;
        }
        .running-header td {
            border: none;
            padding: 0;
            vertical-align: bottom;
        }

        .running-footer {
            position: fixed;
            bottom: -1.35cm;
            left: 0;
            right: 0;
            height: 0.7cm;
            border-top: 0.75pt solid #CBD5E1;
            font-size: 8pt;
            color: #475569;
            padding-top: 3px;
            z-index: 1;
        }
        .running-footer table {
            width: 100%;
            border-collapse: collapse;
        }
        .running-footer td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .page-num:before {
            content: counter(page);
        }

        .page-break {
            page-break-before: always;
        }

        /* Cover layers sit above fixed headers/footers on Page 1 without overflowing flow height */
        .cover-section {
            position: relative;
            z-index: 9999;
            width: 100%;
            height: 1px;
            margin: 0;
            padding: 0;
            overflow: visible;
        }
        .cover-page-bleed {
            position: absolute;
            top: -2.3cm;
            left: -2.5cm;
            width: 210mm;
            height: 297mm;
            margin: 0;
            padding: 0;
            z-index: 9999;
            background: #FFFFFF;
            overflow: hidden;
        }
        .cover-page-bleed img {
            width: 210mm;
            height: 297mm;
            display: block;
        }
        .cover-classic {
            position: absolute;
            top: -2.3cm;
            left: -2.5cm;
            width: 210mm;
            height: 297mm;
            padding: 0;
            margin: 0;
            text-align: center;
            z-index: 9999;
            background: #FFFFFF;
            overflow: hidden;
        }
        .cover-frame {
            position: absolute;
            top: 15mm;
            left: 15mm;
            width: 175.4mm;
            height: 262.4mm;
            border: 2.2pt solid #0F294A;
            padding: 1.5mm;
            margin: 0;
        }
        .cover-frame-inner {
            position: relative;
            width: 154.8mm;
            height: 241.8mm;
            border: 0.8pt solid #D99B26;
            padding: 10mm 10mm;
            margin: 0;
        }
        .cover-badge {
            display: inline-block;
            background: #0F294A;
            color: #FFFFFF;
            font-size: 9pt;
            font-weight: bold;
            letter-spacing: 1px;
            padding: 5px 16px;
            text-transform: uppercase;
            margin-top: 26px;
        }
        .cover-title {
            font-size: 18pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0F294A;
            margin: 14px 0 6px 0;
            line-height: 1.22;
        }
        .cover-sub {
            font-size: 11.5pt;
            color: #334155;
            margin: 4px 0;
        }
        .cover-divider {
            width: 100px;
            height: 2.5pt;
            background: #D99B26;
            margin: 16px auto;
        }
        .cover-year {
            font-size: 13pt;
            font-weight: bold;
            color: #0F294A;
            margin-top: 12px;
        }
        .cover-school-box {
            margin: 28px auto 0 auto;
            width: 82%;
            border-top: 1pt solid #CBD5E1;
            border-bottom: 1pt solid #CBD5E1;
            background: #F8FAFC;
            padding: 12px 14px;
        }
        .cover-school-name {
            font-size: 15pt;
            font-weight: bold;
            color: #0F294A;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .cover-footer {
            position: absolute;
            bottom: 10mm;
            left: 10mm;
            right: 10mm;
            font-size: 11pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0F294A;
            line-height: 1.45;
            border-top: 1.2pt solid #0F294A;
            padding-top: 10px;
        }

        /* Headings */
        .chapter-heading {
            text-align: center;
            font-size: 12.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0F294A;
            margin: 2px 0 12px 0;
            padding-bottom: 6px;
            border-bottom: 1.5pt solid #0F294A;
            line-height: 1.25;
            letter-spacing: 0.3px;
        }
        h3 {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0F294A;
            margin: 11px 0 4px 0;
            padding-left: 6px;
            border-left: 2.5pt solid #1D4ED8;
        }
        p {
            text-align: justify;
            margin: 0 0 5px 0;
        }
        p.indent {
            text-indent: 22px;
        }
        ul, ol {
            margin: 2px 0 7px 18px;
            padding: 0;
        }
        li {
            margin-bottom: 2.5px;
            text-align: justify;
        }

        /* Dinas Eksekutif Modern Tables */
        table.data {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin: 5px 0 10px 0;
            font-size: 8.8pt;
            line-height: 1.22;
        }
        table.data thead {
            display: table-header-group;
        }
        table.data th, table.data td {
            border: 0.6pt solid #64748B;
            padding: 4px 5px;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.data th {
            background-color: #DCE6F1;
            color: #0F294A;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
        }
        table.data th.nowrap, table.data td.nowrap {
            white-space: nowrap;
        }
        table.data tbody tr:nth-child(even) {
            background-color: #F8FAFC;
        }
        table.data tr {
            page-break-inside: avoid;
        }
        table.data tr.total-row td {
            background-color: #E2E8F0;
            font-weight: bold;
            color: #0F294A;
        }

        table.plain {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0;
        }
        table.plain td {
            border: none;
            padding: 2px 3px;
            vertical-align: top;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-bold { font-weight: bold; }
        .small { font-size: 8.2pt; }
        .muted { color: #475569; font-style: italic; }

        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            page-break-inside: avoid;
        }
        .sig-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 6px 12px;
            font-size: 9.8pt;
        }
        .sig-space { height: 48px; }
        .sig-name {
            font-weight: bold;
            text-decoration: underline;
            color: #0F294A;
        }
        .box-center {
            text-align: center;
            font-style: italic;
            font-weight: bold;
            font-size: 10.5pt;
            color: #0F294A;
            padding: 9px 16px;
            margin: 5px 0 10px 0;
            border: 0.9pt solid #94A3B8;
            border-left: 3pt solid #0F294A;
            background: #F8FAFC;
        }
        .chart-wrap {
            text-align: center;
            margin: 8px 0 10px 0;
            page-break-inside: avoid;
            border: 0.6pt solid #CBD5E1;
            padding: 8px;
            background: #FFFFFF;
        }
        .chart-wrap img {
            max-width: 100%;
            height: auto;
        }
        .validation-box {
            border: 0.75pt solid #F59E0B;
            background: #FFFBEB;
            padding: 6px 10px;
            margin: 8px 0;
            font-size: 8.5pt;
            page-break-inside: avoid;
        }

        /* Formal Table of Contents (DomPDF-safe per-row 2-column dot leaders) */
        .toc-list {
            width: 100%;
            margin-top: 8px;
        }
        .toc-item {
            margin-bottom: 4px;
            page-break-inside: avoid;
        }
        .toc-item-l1 {
            margin-top: 8px;
        }
        .toc-item-l1.toc-front {
            margin-top: 3px;
        }
        .toc-item-l2 {
            margin-left: 20px;
        }
        table.toc-row-tbl {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }
        table.toc-row-tbl td {
            border: none;
            padding: 0;
            vertical-align: bottom;
            line-height: 1.38;
        }
        table.toc-row-tbl td.toc-td-main {
            border-bottom: 1pt dotted #64748B;
        }
        .toc-item-l1 td.toc-td-main {
            font-weight: bold;
            font-size: 10pt;
            color: #0F294A;
        }
        .toc-item-l2 td.toc-td-main {
            font-weight: normal;
            font-size: 9.6pt;
            color: #1E293B;
        }
        .toc-label {
            background: #FFFFFF;
            padding-right: 6px;
            position: relative;
            top: 2px;
        }
        table.toc-row-tbl td.toc-td-page {
            width: 28px;
            text-align: right;
            white-space: nowrap;
            padding-left: 6px;
            font-weight: bold;
            font-size: 9.8pt;
            color: #0F294A;
        }
    </style>
</head>
<body>
    <div class="running-header">
        <table>
            <tr>
                <td style="text-align:left;font-weight:bold;color:#0F294A;">{{ $docTitleLabel ?? ('Laporan PBD '.$plan->tahun_perencanaan) }}</td>
                <td style="text-align:right;">{{ $school['nama_sekolah'] ?? '' }}</td>
            </tr>
        </table>
    </div>
    <div class="running-footer">
        <table>
            <tr>
                <td style="text-align:left;">Dokumen Resmi Perencanaan Satuan Pendidikan &bull; NPSN {{ $school['npsn'] ?? '-' }}</td>
                <td style="text-align:right;font-weight:bold;color:#0F294A;">
                    @if (empty($useFormalFooterPageNumbers))
                        Halaman <span class="page-num"></span>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    @yield('content')
</body>
</html>
