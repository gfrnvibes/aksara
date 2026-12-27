@component('cetak.perangkat-ujian._layout', ['judul' => 'Label Pintu Ruang Ujian', 'kegiatan' => $kegiatan, 'kop' => $kop])
    @forelse ($ruangList as $ruang)
        @php
            $pertama = $ruang->penempatan->first()?->nomor_peserta;
            $terakhir = $ruang->penempatan->last()?->nomor_peserta;
        @endphp
        <div class="sheet" style="display: flex; flex-direction: column; justify-content: space-between; border: 4px double #111; padding: 18mm;">
            @include('cetak.perangkat-ujian._kop', ['kop' => $kop])

            <div style="text-align: center; margin: auto 0;">
                <div style="font-size: 15pt; font-weight: 700; letter-spacing: .06em; text-transform: uppercase;">
                    {{ $kegiatan->nama }}
                </div>
                <div style="font-size: 11pt; color: #374151; margin-top: 4px;">
                    Tahun Ajaran {{ $kegiatan->tahunAjaran->nama ?? '-' }} · Semester {{ $kegiatan->semester->getLabel() }}
                </div>

                <div style="margin: 28px 0; padding: 24px 16px; border: 3px solid #111; border-radius: 10px;">
                    <div style="font-size: 46pt; font-weight: 800; letter-spacing: .04em; text-transform: uppercase;">
                        {{ $ruang->nama }}
                    </div>
                </div>

                <div style="font-size: 14pt; font-weight: 600; margin-top: 12px;">
                    Nomor Peserta:
                    <span style="font-family: monospace;">
                        {{ $pertama && $terakhir ? "{$pertama} s.d. {$terakhir}" : 'Belum dipetakan' }}
                    </span>
                </div>
                <div style="font-size: 13pt; margin-top: 8px;">
                    Jumlah Peserta: <strong>{{ $ruang->penempatan->count() }}</strong> Siswa
                </div>
            </div>

            <div style="text-align: center; font-size: 9pt; color: #4b5563;">
                HARAP TENANG · SEDANG BERLANGSUNG UJIAN
            </div>
        </div>
    @empty
        <div class="sheet"><p>Belum ada ruang ujian yang dibuat.</p></div>
    @endforelse
@endcomponent
