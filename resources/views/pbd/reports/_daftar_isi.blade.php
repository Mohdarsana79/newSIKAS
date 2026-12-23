@php
    $tocEntries = $tocEntries ?? app(\App\Services\Pbd\PbdReportTocBuilder::class)->buildEntries(
        $plan,
        $report,
        $paired ?? [],
        is_array($report->sections_json ?? null) ? $report->sections_json : [],
        $docType ?? 'pbd',
        $lampiranConfig ?? []
    );
    $tocPages = $tocPages ?? [];
@endphp
<div class="page-break"></div>
<div class="chapter-heading" data-toc-id="daftar_isi">DAFTAR ISI</div>
<div class="toc-list">
    @foreach ($tocEntries as $entry)
        @php
            $levelClass = ((int) ($entry['level'] ?? 1)) === 2 ? 'toc-item-l2' : 'toc-item-l1';
            $frontClass = !empty($entry['is_front']) ? ' toc-front' : '';
            $pageText = $tocPages[$entry['id']] ?? '99';
        @endphp
        <div class="toc-item {{ $levelClass }}{{ $frontClass }}">
            <table class="toc-row-tbl">
                <tr>
                    <td class="toc-td-main"><span class="toc-label">{{ $entry['label'] }}</span></td>
                    <td class="toc-td-page">{{ $pageText }}</td>
                </tr>
            </table>
        </div>
    @endforeach
</div>
