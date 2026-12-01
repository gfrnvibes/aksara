@php
    /** @var \App\Models\Ujian $ujian */
    /** @var string $dokumen naskah | kunci | kisi-kisi */
    /** @var array<string, list<array<string, mixed>>> $naskah */
    use App\Enums\JenisSoal;
    use App\Filament\Resources\Kelas\KelasResource;
    use App\Models\Soal;

    $kelas = KelasResource::getTingkatOptions()[$ujian->tingkat] ?? $ujian->tingkat;
    $judul = ['naskah' => 'Naskah Soal', 'kunci' => 'Kunci Jawaban', 'kisi-kisi' => 'Kisi-kisi Soal'][$dokumen];
    $semester = $ujian->semester === \App\Enums\Semester::Ganjil ? 'Ganjil' : 'Genap';
    $huruf = range('A', 'Z');
    // Wraps each run of Arabic words so it can be set in a larger Arabic face; input must already be escaped.
    $hurufArab = '\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}';
    $arab = fn (string $aman): string => preg_replace("/[{$hurufArab}]+(?:[\s\x{060C}]+[{$hurufArab}]+)*/u", '<span class="arab">$0</span>', $aman) ?? $aman;
    $html = fn (?string $isi): string => $arab((string) str((string) $isi)->sanitizeHtml());
    $teks = fn (?string $isi): string => $arab(e((string) $isi));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} {{ $ujian->nama }} {{ $ujian->mataPelajaran->nama }} Kelas {{ $kelas }}{{ $dokumen === 'naskah' ? ' Paket '.$paket : '' }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=amiri:400,700" rel="stylesheet">
    <style>
        @page { size: A4 portrait; margin: 7mm 8mm; }
        body { font-family: "Times New Roman", serif; font-size: 9.5pt; line-height: 1.25; color: #000; margin: 0; }
        /* Larger than the Latin text so the harakat stay legible. */
        .arab { font-family: "Amiri", "Traditional Arabic", serif; font-size: 1.35em; line-height: 1.55; }
        /* A question paragraph in Arabic runs right to left on its own; numbered rows keep their order. */
        .isi p { unicode-bidi: plaintext; margin: 0 0 1pt; }
        h1 { font-size: 11pt; text-align: center; margin: 0 0 4pt; text-transform: uppercase; line-height: 1.2; border-bottom: 1.5px solid #000; padding-bottom: 3pt; }
        table { border-collapse: collapse; }
        .identitas { width: 100%; margin-bottom: 4pt; font-size: 9pt; }
        .identitas td { padding: 0.5pt 4pt 0.5pt 0; vertical-align: middle; }
        .isian-garis { display: inline-block; border-bottom: 1px dotted #000; min-width: 45mm; height: 9pt; }
        .paket { border: 1.5px solid #000; font-size: 14pt; font-weight: bold; text-align: center; width: 14mm; }
        .petunjuk { border: 1px solid #000; padding: 2.5pt 5pt; margin-bottom: 4pt; white-space: pre-line; font-size: 8.5pt; line-height: 1.2; }
        h2 { font-size: 9.5pt; margin: 5pt 0 2.5pt; break-after: avoid; }
        h2 small { font-weight: normal; font-style: italic; }
        .isi-naskah.dua-kolom { column-count: 2; column-gap: 5mm; }
        .soal { display: flex; gap: 2.5pt; margin-bottom: 3.5pt; break-inside: avoid; }
        .soal > .no { min-width: 5.5mm; text-align: right; font-weight: bold; }
        .soal > .badan { flex: 1; min-width: 0; }
        .gambar { max-width: 65mm; max-height: 36mm; margin: 2pt 0; display: block; }
        .opsi-daftar { margin-top: 1.5pt; }
        .opsi-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 6pt; row-gap: 1pt; margin-top: 1.5pt; }
        .opsi-item { display: flex; align-items: baseline; gap: 3pt; margin-bottom: 1pt; break-inside: avoid; }
        .kode-opsi { display: inline-flex; align-items: center; gap: 2.5pt; white-space: nowrap; flex-shrink: 0; }
        .kotak { display: inline-block; width: 7.5pt; height: 7.5pt; border: 0.9pt solid #000; vertical-align: middle; flex-shrink: 0; }
        .teks-opsi { flex: 1; min-width: 0; }
        .opsi-item .gambar { max-width: 40mm; max-height: 24mm; }
        .bs, .jodoh, .daftar { width: 100%; margin-top: 2pt; font-size: 9pt; }
        .bs th, .bs td, .daftar th, .daftar td { border: 1px solid #000; padding: 1.5pt 4pt; vertical-align: top; }
        .bs th:nth-last-child(-n+2), .bs td:nth-last-child(-n+2) { width: 9mm; text-align: center; }
        .jodoh th, .jodoh td { border: 1px solid #000; padding: 2pt 4pt; vertical-align: middle; }
        .jodoh th { background: #f3f4f6; font-size: 8.5pt; }
        .jodoh .kol-kiri { width: 42%; }
        .jodoh .kol-garis { width: 16%; text-align: center; color: #555; letter-spacing: 1px; }
        .jodoh .kol-kanan { width: 42%; }
        .daftar th { background: #eee; }
        .tengah { text-align: center; }
        .pedoman { white-space: pre-line; }
        .halaman-paket { break-before: page; }
        .tanpa-cetak { position: sticky; top: 0; z-index: 20; background: #fffbe6; border-bottom: 1px solid #e5d9a8; padding: 6px 10px; font-family: sans-serif; font-size: 13px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .lembar { max-width: 194mm; margin: 0 auto; }
        @media print {
            .tanpa-cetak { display: none !important; }
            .lembar { max-width: none; }
        }
    </style>
</head>
<body>
    <div class="tanpa-cetak">
        <button type="button" onclick="window.print()">Cetak</button>
        <span>Atur kertas <strong>A4</strong> (210 × 297 mm), margin <strong>Narrow</strong>, dan nonaktifkan "Headers and footers" di dialog cetak browser.</span>
        @if ($dokumen === 'naskah')
            <span id="info-halaman" style="margin-left:auto;font-weight:600;color:#065f46;"></span>
        @endif
    </div>

    <div class="lembar" id="lembar-ujian">
        <h1>{{ $judul }} — {{ $ujian->nama }} (TA {{ $ujian->tahunAjaran->nama }} · Semester {{ $semester }})</h1>

        <table class="identitas">
            <tr>
                <td style="width: 24mm">Nama Siswa</td><td style="width: 68mm">: <span class="isian-garis"></span></td>
                <td style="width: 24mm">Mata Pelajaran</td><td>: {{ $ujian->mataPelajaran->nama }}</td>
                @if ($dokumen === 'naskah')
                    <td rowspan="2" class="paket">{{ $paket }}</td>
                @endif
            </tr>
            <tr>
                <td>Kelas</td><td>: <span class="isian-garis" style="min-width: 24mm"></span> (Tingkat {{ $kelas }})</td>
                <td>Hari / Waktu</td><td>: {{ $ujian->tanggal?->translatedFormat('d M Y') ?? '............' }} · {{ $ujian->durasi_menit }} menit</td>
            </tr>
        </table>

        @if ($dokumen === 'naskah')
            @if (filled($ujian->petunjuk))
                <div class="petunjuk"><strong>Petunjuk Umum:</strong> {{ $ujian->petunjuk }}</div>
            @endif

            <div id="isi-naskah" class="isi-naskah">
                @foreach ($naskah[$paket] as $i => $bagian)
                    <h2>{{ $huruf[$i] }}. {{ $bagian['jenis']->getLabel() }} <small>{{ $bagian['jenis']->petunjukNaskah() }}</small></h2>

                    @foreach ($bagian['butir'] as $butir)
                        @php $soal = $butir['soal']; @endphp
                        <div class="soal">
                            <div class="no">{{ $butir['nomor'] }}.</div>
                            <div class="badan">
                                <div class="isi">{!! $html($soal->pertanyaan) !!}</div>
                                @if ($soal->gambar)
                                    <img class="gambar" src="{{ Soal::urlGambar($soal->gambar) }}" alt="Gambar soal {{ $butir['nomor'] }}">
                                @endif

                                @switch($soal->jenis)
                                    @case(JenisSoal::PilihanGanda)
                                    @case(JenisSoal::PgKompleks)
                                        @php
                                            $opsiList = $butir['opsi'];
                                            $tanpaGambar = collect($opsiList)->every(fn ($o) => empty($o['gambar']));
                                            $semuaSingkat = $tanpaGambar && collect($opsiList)->every(fn ($o) => mb_strlen(trim(strip_tags((string) $o['teks']))) <= 34);
                                            $urutanGrid = ($semuaSingkat && count($opsiList) === 4)
                                                ? [$opsiList[0], $opsiList[2], $opsiList[1], $opsiList[3]]
                                                : $opsiList;
                                        @endphp
                                        <div @class(['opsi-grid-2' => $semuaSingkat, 'opsi-daftar' => ! $semuaSingkat])>
                                            @foreach ($urutanGrid as $opsi)
                                                <div class="opsi-item">
                                                    <span class="kode-opsi">
                                                        @if ($soal->jenis === JenisSoal::PgKompleks)
                                                            <span class="kotak" aria-hidden="true"></span>
                                                        @endif
                                                        <span>{{ $opsi['huruf'] }}.</span>
                                                    </span>
                                                    <span class="teks-opsi">
                                                        {!! $teks($opsi['teks']) !!}
                                                        @if ($opsi['gambar'])
                                                            <img class="gambar" src="{{ Soal::urlGambar($opsi['gambar']) }}" alt="Pilihan {{ $opsi['huruf'] }}">
                                                        @endif
                                                    </span>
                                                </div>
                                            @endforeach
                                        </div>
                                        @break
                                    @case(JenisSoal::BenarSalah)
                                        <table class="bs">
                                            <tr><th style="width: 8mm">No</th><th>Pernyataan</th><th>B</th><th>S</th></tr>
                                            @foreach ($butir['opsi'] as $opsi)
                                                <tr><td class="tengah">{{ $opsi['huruf'] }}</td><td>{!! $teks($opsi['teks']) !!}</td><td></td><td></td></tr>
                                            @endforeach
                                        </table>
                                        @break
                                    @case(JenisSoal::Menjodohkan)
                                        <table class="jodoh">
                                            <thead>
                                                <tr>
                                                    <th class="kol-kiri">Pernyataan / Premis</th>
                                                    <th class="kol-garis tengah">Tarik Garis</th>
                                                    <th class="kol-kanan">Pasangan / Jawaban</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @for ($r = 0; $r < max(count($butir['opsi']), count($butir['kanan'])); $r++)
                                                    <tr>
                                                        <td class="kol-kiri">@isset($butir['opsi'][$r])<strong>{{ $butir['opsi'][$r]['huruf'] }}.</strong> {!! $teks($butir['opsi'][$r]['teks']) !!}@endisset</td>
                                                        <td class="kol-garis">• &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; •</td>
                                                        <td class="kol-kanan">@isset($butir['kanan'][$r])<strong>{{ $butir['kanan'][$r]['huruf'] }}.</strong> {!! $teks($butir['kanan'][$r]['teks']) !!}@endisset</td>
                                                    </tr>
                                                @endfor
                                            </tbody>
                                        </table>
                                        @break
                                @endswitch
                            </div>
                        </div>
                    @endforeach
                @endforeach
            </div>
        @elseif ($dokumen === 'kunci')
            @foreach ($naskah as $kodePaket => $bagianPaket)
                <div @class(['halaman-paket' => ! $loop->first])>
                    <h2>Paket {{ $kodePaket }}</h2>
                    <table class="daftar">
                        <tr><th style="width: 10mm">No</th><th style="width: 32mm">Jenis</th><th>Kunci</th><th style="width: 14mm">Bobot</th></tr>
                        @foreach ($bagianPaket as $bagian)
                            @foreach ($bagian['butir'] as $butir)
                                <tr>
                                    <td class="tengah">{{ $butir['nomor'] }}</td>
                                    <td>{{ $bagian['jenis']->getLabel() }}</td>
                                    <td @class(['pedoman' => $bagian['jenis'] === JenisSoal::Esai])>{!! $teks($butir['kunci']) !!}</td>
                                    <td class="tengah">{{ $butir['bobot'] }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        <tr><th colspan="3" style="text-align: right">Skor maksimal</th><th>{{ collect($bagianPaket)->flatMap(fn ($b) => $b['butir'])->sum('bobot') }}</th></tr>
                    </table>
                </div>
            @endforeach
        @else
            <table class="daftar">
                <tr><th style="width: 10mm">No</th><th>Materi</th><th>Indikator Soal</th><th style="width: 22mm">Level</th><th style="width: 30mm">Bentuk Soal</th><th style="width: 14mm">Bobot</th></tr>
                @foreach ($naskah[$paket] as $bagian)
                    @foreach ($bagian['butir'] as $butir)
                        @php $soal = $butir['soal']; @endphp
                        <tr>
                            <td class="tengah">{{ $butir['nomor'] }}</td>
                            <td>{{ $soal->materi }}</td>
                            <td>{{ $soal->indikator ?? '-' }}</td>
                            <td class="tengah">{{ $soal->level_kognitif ? $soal->level_kognitif->value.' / '.$soal->level_kognitif->level() : '-' }}</td>
                            <td>{{ $bagian['jenis']->getLabel() }}</td>
                            <td class="tengah">{{ $butir['bobot'] }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </table>
        @endif
    </div>

    @if ($dokumen === 'naskah')
        <script>
            (() => {
                const lembar = document.getElementById('lembar-ujian');
                const isi = document.getElementById('isi-naskah');
                const info = document.getElementById('info-halaman');
                if (!lembar || !isi) return;

                // 4 halaman A4 portrait dengan margin narrow (tinggi cetak efektif ~281mm/halaman).
                const pxPerMm = 96 / 25.4;
                const batas4HalamanPx = 4 * 278 * pxPerMm;

                function sesuaikanEmpatHalaman() {
                    if (lembar.scrollHeight > batas4HalamanPx) {
                        isi.classList.add('dua-kolom');
                    }

                    const ukuranFont = [9.5, 9, 8.5, 8, 7.5, 7];
                    for (const pt of ukuranFont) {
                        document.body.style.fontSize = pt + 'pt';
                        if (lembar.scrollHeight <= batas4HalamanPx) {
                            break;
                        }
                    }

                    if (lembar.scrollHeight > batas4HalamanPx) {
                        document.querySelectorAll('.soal').forEach((el) => {
                            el.style.marginBottom = '1.5pt';
                        });
                    }

                    if (info) {
                        const estimasi = Math.max(1, Math.min(4, Math.ceil(lembar.scrollHeight / (280 * pxPerMm))));
                        info.textContent = `Estimasi cetak: ${estimasi} halaman A4`;
                    }
                }

                window.addEventListener('load', sesuaikanEmpatHalaman);
                window.addEventListener('beforeprint', sesuaikanEmpatHalaman);
            })();
        </script>
    @endif
</body>
</html>
