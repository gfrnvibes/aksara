@component('cetak.perangkat-ujian._layout', ['judul' => 'Laporan Pelaksanaan Ujian', 'kegiatan' => $kegiatan, 'kop' => $kop])
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">LAPORAN PELAKSANAAN {{ strtoupper($kegiatan->nama) }}</div>
        <div class="doc-sub">Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }} · Semester {{ $kegiatan->semester->getLabel() }}</div>

        <div class="kpi-grid">
            <div class="kpi-box">
                <div class="kpi-label">Peserta Terpetakan</div>
                <div class="kpi-val">{{ $rekap['total_peserta_terpetakan'] }}</div>
            </div>
            <div class="kpi-box">
                <div class="kpi-label">Ruang &amp; Sesi</div>
                <div class="kpi-val">{{ $rekap['total_ruang'] }} / {{ $rekap['total_sesi'] }}</div>
            </div>
            <div class="kpi-box">
                <div class="kpi-label">Kehadiran</div>
                <div class="kpi-val">{{ $rekap['persen_kehadiran'] !== null ? $rekap['persen_kehadiran'].'%' : '—' }}</div>
            </div>
            <div class="kpi-box">
                <div class="kpi-label">Ketuntasan KKM</div>
                <div class="kpi-val">{{ $rekap['persen_tuntas_keseluruhan'] !== null ? $rekap['persen_tuntas_keseluruhan'].'%' : '—' }}</div>
            </div>
        </div>

        <h4 style="margin: 12px 0 4px;">A. Ringkasan Ketuntasan per Mata Pelajaran</h4>
        <table class="tbl">
            <thead>
                <tr>
                    <th>Mata Pelajaran</th>
                    <th>Tingkat</th>
                    <th>KKM</th>
                    <th>Dinilai</th>
                    <th>Rata-rata</th>
                    <th>% Tuntas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rekap['rekap_ujian'] as $u)
                    <tr>
                        <td>{{ $u['mapel'] }}</td>
                        <td>{{ \App\Filament\Resources\Kelas\KelasResource::getTingkatOptions()[$u['tingkat']] ?? $u['tingkat'] }}</td>
                        <td>{{ $u['kkm'] }}</td>
                        <td>{{ $u['jumlah_dinilai'] }}</td>
                        <td>{{ $u['rata_rata'] ?? '—' }}</td>
                        <td>{{ $u['persen_tuntas'] !== null ? $u['persen_tuntas'].'%' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align: center;">Belum ada data ujian.</td></tr>
                @endforelse
            </tbody>
        </table>

        <h4 style="margin: 12px 0 4px;">B. Evaluasi &amp; Tindak Lanjut</h4>
        <div style="border: 1px solid #d1d5db; border-radius: 6px; padding: 10px; min-height: 70px; white-space: pre-line; line-height: 1.55;">{{ $kegiatan->evaluasi_pelaksanaan ?: 'Pelaksanaan ujian berjalan dengan tertib, lancar, dan sesuai jadwal yang ditetapkan.' }}</div>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
