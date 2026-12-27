@component('cetak.perangkat-ujian._layout', ['judul' => 'Jadwal Ujian & Pengawas Ruang', 'kegiatan' => $kegiatan, 'kop' => $kop])
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">JADWAL UJIAN &amp; PENGAWAS RUANG</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        <table class="tbl">
            <thead>
                <tr>
                    <th>Hari / Tanggal</th>
                    <th>Waktu</th>
                    <th>Mata Pelajaran</th>
                    @foreach ($ruangList as $ruang)
                        <th style="text-align: center;">{{ $ruang->nama }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($jadwalList as $sesi)
                    @if ($sesi->is_istirahat)
                        <tr style="background: #f9fafb;">
                            <td colspan="{{ 3 + $ruangList->count() }}" style="text-align: center; font-style: italic;">
                                {{ $sesi->tanggal->translatedFormat('l, d M Y') }} · {{ $sesi->rentangJam() }} — {{ $sesi->nama_mapel }}
                            </td>
                        </tr>
                    @else
                        <tr>
                            <td>{{ $sesi->tanggal->translatedFormat('l, d M Y') }}</td>
                            <td style="white-space: nowrap;">{{ $sesi->rentangJam() }}</td>
                            <td><strong>{{ $sesi->nama_mapel }}</strong></td>
                            @foreach ($ruangList as $ruang)
                                @php $plot = $sesi->pengawasSesi->firstWhere('ruang_ujian_id', $ruang->id); @endphp
                                <td style="text-align: center;">{{ $plot?->pengawas?->nama ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="{{ 3 + $ruangList->count() }}" style="text-align: center;">Belum ada jadwal ujian.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
