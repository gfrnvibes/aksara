@component('cetak.perangkat-ujian._layout', ['judul' => 'Daftar Hadir Panitia & Pengawas', 'kegiatan' => $kegiatan, 'kop' => $kop])
    @php
        $pengawasUnik = $jadwalList->flatMap(fn ($s) => $s->pengawasSesi)->pluck('pengawas')->filter()->unique('id')->sortBy('nama')->values();
    @endphp
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">DAFTAR HADIR PANITIA UJIAN</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        <table class="tbl">
            <thead>
                <tr>
                    <th style="width: 30px;">No</th>
                    <th>Nama Panitia</th>
                    <th>Jabatan</th>
                    <th style="width: 140px;">Tanda Tangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($kegiatan->panitia as $i => $p)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $p->gtk->nama }}</td>
                        <td>{{ $p->jabatan }}</td>
                        <td style="height: 28px;">{{ $i + 1 }}. ..................</td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="text-align: center;">Belum ada data panitia.</td></tr>
                @endforelse
            </tbody>
        </table>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>

    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">DAFTAR HADIR PENGAWAS RUANG UJIAN</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        <table class="tbl">
            <thead>
                <tr>
                    <th style="width: 30px;">No</th>
                    <th>Nama Pengawas</th>
                    <th style="width: 160px;">Tanda Tangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pengawasUnik as $i => $gtk)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $gtk->nama }}</td>
                        <td style="height: 28px;">{{ $i + 1 }}. ..................</td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align: center;">Belum ada pengawas yang di-plot.</td></tr>
                @endforelse
            </tbody>
        </table>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
