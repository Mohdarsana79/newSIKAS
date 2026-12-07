@php
    $namaPenerima = trim((string) ($bku?->nama_penerima_pembayaran ?? ''));
    $namaToko = trim((string) ($bku?->nama_toko ?? ''));
    $primaryName = $namaPenerima !== '' ? $namaPenerima : ($namaToko !== '' ? $namaToko : '-');
    $hasSeparateToko = $namaPenerima !== '' && $namaToko !== '' && strcasecmp($namaToko, $namaPenerima) !== 0;
@endphp
{{ $primaryName }}@if ($hasSeparateToko)<br><span style="font-size: 0.9em;">{{ $namaToko }}</span>@endif
