@component('cetak.perangkat-ujian._layout', ['judul' => 'Tata Tertib Ujian', 'kegiatan' => $kegiatan, 'kop' => $kop])
    @foreach ([
        ['judul' => 'TATA TERTIB PESERTA UJIAN', 'isi' => $tataTertibPeserta],
        ['judul' => 'TATA TERTIB PENGAWAS RUANG UJIAN', 'isi' => $tataTertibPengawas],
    ] as $bagian)
        <div class="sheet">
            @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
            <div class="doc-title">{{ $bagian['judul'] }}</div>
            <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

            <div style="margin-top: 16px; line-height: 1.75; font-size: 10.5pt; white-space: pre-line;">{{ $bagian['isi'] }}</div>

            @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
        </div>
    @endforeach
@endcomponent
