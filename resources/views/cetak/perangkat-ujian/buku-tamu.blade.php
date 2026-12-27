@component('cetak.perangkat-ujian._layout', ['judul' => 'Buku Tamu & Monitoring Ujian', 'kegiatan' => $kegiatan, 'kop' => $kop])
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">BUKU TAMU &amp; MONITORING PELAKSANAAN UJIAN</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        <table class="tbl">
            <thead>
                <tr>
                    <th style="width: 28px;">No</th>
                    <th style="width: 90px;">Tanggal</th>
                    <th>Nama Lengkap</th>
                    <th>Jabatan / Instansi</th>
                    <th>Catatan Monitoring / Keperluan</th>
                    <th style="width: 90px;">Paraf</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($kegiatan->bukuTamu as $i => $tamu)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $tamu->tanggal->translatedFormat('d/m/Y') }}</td>
                        <td>{{ $tamu->nama_tamu }}</td>
                        <td>{{ $tamu->jabatan_instansi ?: '-' }}</td>
                        <td>{{ $tamu->keperluan_catatan }}</td>
                        <td style="height: 26px;"></td>
                    </tr>
                @endforeach
                @for ($row = $kegiatan->bukuTamu->count() + 1; $row <= max(8, $kegiatan->bukuTamu->count()); $row++)
                    <tr>
                        <td>{{ $row }}</td>
                        <td style="height: 28px;"></td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                @endfor
            </tbody>
        </table>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
