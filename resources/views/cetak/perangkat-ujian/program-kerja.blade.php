@component('cetak.perangkat-ujian._layout', ['judul' => 'Program Kerja Panitia Ujian', 'kegiatan' => $kegiatan, 'kop' => $kop])
    <div class="sheet">
        @include('cetak.perangkat-ujian._kop', ['kop' => $kop])
        <div class="doc-title">PROGRAM KERJA PANITIA UJIAN</div>
        <div class="doc-sub">{{ $kegiatan->nama }} · Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }}</div>

        @if ($kegiatan->panitia->isNotEmpty())
            <div style="margin-bottom: 12px;">
                <strong>Susunan Panitia:</strong>
                <table class="tbl">
                    <thead>
                        <tr>
                            <th style="width: 32px;">No</th>
                            <th>Nama</th>
                            <th>Jabatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($kegiatan->panitia as $i => $p)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $p->gtk->nama }}</td>
                                <td>{{ $p->jabatan }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div style="line-height: 1.65; white-space: pre-line;">{{ $programKerja }}</div>

        @include('cetak.perangkat-ujian._ttd', ['kegiatan' => $kegiatan])
    </div>
@endcomponent
