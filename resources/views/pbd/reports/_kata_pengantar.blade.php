@php
    $peng = $paired['penganggaran'];
    $pengesahan = $paired['pengesahan'] ?? [];
    $tempat = $pengesahan['tempat'] ?? ($plan->tempat_pengesahan ?: $school['kecamatan_clean']);
    $tanggalFormatted = $pengesahan['tanggal_formatted'] ?? null;
@endphp
<div class="page-break"></div>
<div class="chapter-heading" data-toc-id="kata_pengantar">KATA PENGANTAR</div>
@foreach ($intro['kata_pengantar'] ?? [] as $para)
    <p class="indent">{{ $para }}</p>
@endforeach

<div style="margin-top:36px;text-align:right;">
    {{ $tempat }}, {{ $tanggalFormatted ?: '.......................... 20....' }}<br>
    Kepala Sekolah,
    <div style="height:56px;"></div>
    <strong>{{ $peng['kepala_sekolah'] ?: '................................' }}</strong>
    @if (!empty($peng['nip_kepala_sekolah']))
        <br>{{ $peng['jenis_nip_kepala_sekolah'] }} {{ $peng['nip_kepala_sekolah'] }}
    @endif
</div>
