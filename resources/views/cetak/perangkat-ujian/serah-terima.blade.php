@component('cetak.perangkat-ujian._layout', ['judul' => 'Bukti Serah Terima Naskah & LJK', 'kegiatan' => $kegiatan, 'kop' => $kop])
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">BUKTI SERAH TERIMA NASKAH SOAL &amp; LEMBAR JAWABAN</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        <table class="tbl">
            <thead>
                <tr>
                    <th>Tanggal / Jam</th>
                    <th>Mata Pelajaran</th>
                    <th>Ruang</th>
                    <th>Jml Peserta</th>
                    <th>Pengawas Ruang</th>
                    <th style="width: 95px;">TTD Ambil</th>
                    <th style="width: 95px;">TTD Kembali</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($jadwalList->where('is_istirahat', false) as $sesi)
                    @foreach ($ruangList as $ruang)
                        @php $plot = $sesi->pengawasSesi->firstWhere('ruang_ujian_id', $ruang->id); @endphp
                        <tr>
                            <td>{{ $sesi->tanggal->translatedFormat('d/m/Y') }}<br>{{ $sesi->rentangJam() }}</td>
                            <td>{{ $sesi->nama_mapel }}</td>
                            <td>{{ $ruang->nama }}</td>
                            <td style="text-align: center;">{{ $ruang->penempatan->count() }}</td>
                            <td>{{ $plot?->pengawas?->nama ?? '________' }}</td>
                            <td style="height: 28px;"></td>
                            <td></td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="7" style="text-align: center;">Belum ada jadwal ujian.</td></tr>
                @endforelse
            </tbody>
        </table>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
