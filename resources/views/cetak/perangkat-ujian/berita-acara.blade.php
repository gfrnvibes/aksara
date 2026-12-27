@component('cetak.perangkat-ujian._layout', ['judul' => 'Berita Acara Pelaksanaan Ujian', 'kegiatan' => $kegiatan, 'kop' => $kop])
    @php
        $items = [];
        foreach ($jadwalList->where('is_istirahat', false) as $sesi) {
            if ($filterJadwalId !== null && $sesi->id !== $filterJadwalId) {
                continue;
            }
            foreach ($ruangList as $ruang) {
                if ($filterRuangId !== null && $ruang->id !== $filterRuangId) {
                    continue;
                }
                $plot = $sesi->pengawasSesi->firstWhere('ruang_ujian_id', $ruang->id);
                $items[] = [
                    'sesi' => $sesi,
                    'ruang' => $ruang,
                    'plot' => $plot,
                    'terdaftar' => $ruang->penempatan->count(),
                ];
            }
        }
    @endphp

    @forelse ($items as $item)
        @php
            $sesi = $item['sesi'];
            $ruang = $item['ruang'];
            $plot = $item['plot'];
        @endphp
        <div class="sheet">
            @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
            <div class="doc-title">BERITA ACARA PELAKSANAAN UJIAN</div>
            <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

            <p style="line-height: 1.6;">
                Pada hari ini, <strong>{{ $sesi->tanggal->translatedFormat('l') }}</strong> tanggal
                <strong>{{ $sesi->tanggal->translatedFormat('d F Y') }}</strong>, telah dilaksanakan
                {{ $kegiatan->nama }} dengan rincian sebagai berikut:
            </p>

            <table class="tbl">
                <tr><th style="width: 34%;">Mata Pelajaran</th><td>{{ $sesi->nama_mapel }}</td></tr>
                <tr><th>Waktu Pelaksanaan</th><td>{{ $sesi->rentangJam() }}</td></tr>
                <tr><th>Ruang Ujian</th><td>{{ $ruang->nama }}</td></tr>
                <tr><th>Jumlah Peserta Terdaftar</th><td>{{ $item['terdaftar'] }} siswa</td></tr>
                <tr><th>Jumlah Peserta Hadir</th><td>{{ $plot?->jumlah_hadir ?? '________' }} siswa</td></tr>
                <tr><th>Jumlah Peserta Tidak Hadir</th><td>{{ $plot?->jumlah_tidak_hadir ?? '________' }} siswa</td></tr>
                <tr><th>Pengawas Ruang</th><td>{{ $plot?->pengawas?->nama ?? '________________________' }}</td></tr>
                <tr><th>Catatan Kejadian</th><td style="min-height: 60px;">{{ $plot?->catatan_kejadian ?: 'Pelaksanaan ujian berlangsung tertib, aman, dan lancar.' }}</td></tr>
            </table>

            <p style="margin-top: 12px;">Demikian berita acara ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.</p>

            <div class="ttd-grid">
                <div class="ttd-box">
                    <div>Pengawas Ruang,</div>
                    <div class="ttd-space"></div>
                    <div style="font-weight: 700; text-decoration: underline;">{{ $plot?->pengawas?->nama ?? '________________' }}</div>
                </div>
                <div class="ttd-box">
                    <div>Ketua Panitia Ujian,</div>
                    <div class="ttd-space"></div>
                    <div style="font-weight: 700; text-decoration: underline;">{{ $kegiatan->ketuaPanitia?->nama ?? '________________' }}</div>
                </div>
            </div>
        </div>
    @empty
        <div class="sheet"><p>Belum ada sesi dan ruang ujian.</p></div>
    @endforelse
@endcomponent
