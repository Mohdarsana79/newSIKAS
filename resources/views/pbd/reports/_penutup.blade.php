@php
    $babLabel = $babLabel ?? 'BAB VI';
@endphp
<div class="page-break"></div>
<div class="chapter-heading" data-toc-id="bab6">{{ $babLabel }}<br>PENUTUP</div>

<h3 data-toc-id="bab6_a">A. Kesimpulan</h3>
<ol>
    @foreach ($monev['kesimpulan'] ?? [] as $k)
        <li>{{ $k }}</li>
    @endforeach
</ol>

<h3 data-toc-id="bab6_b">B. Rekomendasi</h3>
<ul>
    @foreach ($monev['rekomendasi'] ?? [] as $r)
        <li>{{ $r }}</li>
    @endforeach
</ul>

<h3 data-toc-id="bab6_c">C. Penutup</h3>
<p class="indent">{{ $monev['penutup'] ?? '' }}</p>
