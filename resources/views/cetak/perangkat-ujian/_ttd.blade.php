@php
    $namaKepala = $kegiatan->tahunAjaran->kepala_madrasah ?: ($kegiatan->penandaTangan?->nama ?? '________________');
    $nipKepala = $kegiatan->tahunAjaran->nip_kepala_madrasah ?: $kegiatan->penandaTangan?->nip;
    $ketua = $kegiatan->ketuaPanitia;
@endphp
<div class="ttd-grid">
    <div class="ttd-box">
        <div>Mengetahui,</div>
        <div>Kepala Madrasah</div>
        <div class="ttd-space"></div>
        <div style="font-weight: 700; text-decoration: underline;">{{ $namaKepala }}</div>
        @if ($nipKepala)
            <div style="font-size: 8.5pt;">NIP. {{ $nipKepala }}</div>
        @endif
    </div>
    <div class="ttd-box">
        <div>{{ now()->translatedFormat('d F Y') }}</div>
        <div>Ketua Panitia Ujian</div>
        <div class="ttd-space"></div>
        <div style="font-weight: 700; text-decoration: underline;">{{ $ketua?->nama ?? '________________' }}</div>
        @if ($ketua?->nip)
            <div style="font-size: 8.5pt;">NIP. {{ $ketua->nip }}</div>
        @endif
    </div>
</div>
