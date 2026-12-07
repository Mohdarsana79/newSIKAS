@php
    $showEnabled = ! empty($showTokoPenerima);
    $namaPenerima = trim((string) ($bku?->nama_penerima_pembayaran ?? ''));
    $namaToko = trim((string) ($bku?->nama_toko ?? ''));
    $fallbackDots = $dots ?? '..........................................';
    $renderStyle = $style ?? 'block';
    $isBoldDots = ! empty($boldDots);
    $hasDistinctBoth = $namaPenerima !== '' && $namaToko !== '' && strcasecmp($namaPenerima, $namaToko) !== 0;
    $singleDisplay = $namaPenerima !== '' ? $namaPenerima : $namaToko;
@endphp

@if ($renderStyle === 'block')
    @if ($showEnabled && $hasDistinctBoth)
        <p class="name">{{ $namaPenerima }}</p>
        <p class="nip">{{ $namaToko }}</p>
    @elseif ($showEnabled && $singleDisplay !== '')
        <p class="name">{{ $singleDisplay }}</p>
        <p class="nip">&nbsp;</p>
    @else
        <p class="name">{{ $fallbackDots }}</p>
        <p class="nip">&nbsp;</p>
    @endif
@else
    @if ($showEnabled && $hasDistinctBoth)
        <b>{{ $namaPenerima }}</b><br>
        <span style="font-size: 9pt;">{{ $namaToko }}</span>
    @elseif ($showEnabled && $singleDisplay !== '')
        <b>{{ $singleDisplay }}</b>
    @elseif ($isBoldDots)
        <b>{{ $fallbackDots }}</b>
    @else
        {{ $fallbackDots }}
    @endif
@endif
