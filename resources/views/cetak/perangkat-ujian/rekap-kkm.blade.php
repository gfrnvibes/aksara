@component('cetak.perangkat-ujian._layout', ['judul' => 'Rekap Nilai & Ketuntasan KKM', 'kegiatan' => $kegiatan, 'kop' => $kop])
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">REKAP NILAI &amp; KETUNTASAN KKM</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        <table class="tbl">
            <thead>
                <tr>
                    <th style="width: 28px;">No</th>
                    <th>Mata Pelajaran</th>
                    <th>Tingkat</th>
                    <th>KKM</th>
                    <th>Dinilai</th>
                    <th>Tuntas</th>
                    <th>Rata-rata</th>
                    <th>% Tuntas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rekap['rekap_ujian'] as $i => $u)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $u['mapel'] }}</td>
                        <td>{{ \App\Filament\Resources\Kelas\KelasResource::getTingkatOptions()[$u['tingkat']] ?? $u['tingkat'] }}</td>
                        <td>{{ $u['kkm'] }}</td>
                        <td>{{ $u['jumlah_dinilai'] }} / {{ $u['jumlah_peserta'] }}</td>
                        <td>{{ $u['jumlah_tuntas'] }}</td>
                        <td>{{ $u['rata_rata'] ?? '—' }}</td>
                        <td>{{ $u['persen_tuntas'] !== null ? $u['persen_tuntas'].'%' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align: center;">Belum ada data nilai ujian.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($rekap['rekap_kelas'] !== [])
            <h4 style="margin: 14px 0 4px;">Rekap Ketuntasan per Kelas</h4>
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Kelas</th>
                        <th>Dinilai</th>
                        <th>Tuntas KKM</th>
                        <th>Rata-rata</th>
                        <th>% Tuntas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rekap['rekap_kelas'] as $k)
                        <tr>
                            <td>{{ $k['kelas'] }}</td>
                            <td>{{ $k['jumlah_dinilai'] }}</td>
                            <td>{{ $k['jumlah_tuntas'] }}</td>
                            <td>{{ $k['rata_rata'] ?? '—' }}</td>
                            <td>{{ $k['persen_tuntas'] !== null ? $k['persen_tuntas'].'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
