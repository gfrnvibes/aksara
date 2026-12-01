@php
    /** @var \App\Models\Ujian $ujian */
    use App\Enums\JenisSoal;
    use App\Filament\Resources\Kelas\KelasResource;
    use App\Services\Cbt\NaskahUjian;

    $tingkatLabel = KelasResource::getTingkatOptions()[$ujian->tingkat] ?? $ujian->tingkat;
    $daftarPaket = $ujian->daftarPaket();
    $huruf = ['A', 'B', 'C', 'D', 'E'];

    $struktur = $ujian->isMgmp()
        ? ($ujian->struktur_soal ?? collect(range(1, 40))->map(fn (int $n): array => ['nomor' => $n, 'jenis' => 'pg', 'jumlah_opsi' => 4, 'bobot' => 1])->all())
        : collect(NaskahUjian::susun($ujian, 'A'))
            ->flatMap(fn (array $bagian): array => collect($bagian['butir'])->map(fn (array $b): array => [
                'nomor' => $b['nomor'],
                'jenis' => $bagian['jenis']->value,
                'jumlah_opsi' => count($b['opsi'] ?? []),
                'jumlah_kanan' => count($b['kanan'] ?? []),
                'bobot' => $b['bobot'],
            ])->all())
            ->values()
            ->all();

    $pg = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? 'pg') === JenisSoal::PilihanGanda->value)->values();
    $pgKompleks = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::PgKompleks->value)->values();
    $benarSalah = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::BenarSalah->value)->values();
    $menjodohkan = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::Menjodohkan->value)->values();
    $esai = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::Esai->value)->values();

    $kolomPg = 0;
    $kolomPgk = 0;
    if ($pg->isNotEmpty() && $pgKompleks->isNotEmpty()) {
        $totalPg = $pg->count() + $pgKompleks->count();
        $kolomPgk = max(1, min(3, (int) round(($pgKompleks->count() / $totalPg) * 4)));
        $kolomPg = 4 - $kolomPgk;
    } elseif ($pg->isNotEmpty()) {
        $kolomPg = 4;
    } elseif ($pgKompleks->isNotEmpty()) {
        $kolomPgk = 4;
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Lembar Jawaban Siswa · {{ $ujian->nama }}</title>
    <style>
        @page { size: A4 portrait; margin: 6mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5pt; color: #000; margin: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .tanpa-cetak { position: sticky; top: 0; background: #fffbe6; border-bottom: 1px solid #e5d9a8; padding: 8px 12px; font-size: 12px; z-index: 10; }
        .lembar-ljk { position: relative; width: 196mm; min-height: 280mm; margin: 0 auto; padding: 7mm 8mm 6mm; box-sizing: border-box; page-break-after: always; }
        .lembar-ljk:last-child { page-break-after: auto; }
        /* Pakai border solid agar kotak hitam sudut selalu tercetak meski opsi Background Graphics dimatikan. */
        .marker { position: absolute; width: 0; height: 0; border: 2.75mm solid #000; background: #000; }
        .marker.tl { top: 1mm; left: 1mm; }
        .marker.tr { top: 1mm; right: 1mm; }
        .marker.bl { bottom: 1mm; left: 1mm; }
        .marker.br { bottom: 1mm; right: 1mm; }
        .header { border-bottom: 1.5px solid #000; padding-bottom: 2.5mm; margin-bottom: 2.5mm; }
        .header h1 { font-size: 11.5pt; margin: 0 0 2.5mm; text-align: center; text-transform: uppercase; }
        .identitas { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        .identitas td { padding: 1.5px 6px 1.5px 0; vertical-align: bottom; }
        .isian-garis { display: inline-block; border-bottom: 1px dotted #000; min-width: 52mm; height: 9pt; }
        .seksi-judul { font-size: 8pt; font-weight: bold; margin: 2mm 0 1mm; text-transform: uppercase; }
        .blok-objektif { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 3mm; margin-top: 1.5mm; align-items: start; }
        .kolom-grup-inner { display: grid; gap: 2.5mm; }
        .kolom-vertikal { display: flex; flex-direction: column; }
        .baris { display: flex; align-items: center; gap: 1.2mm; padding: 0.65mm 0; border-bottom: 0.5px dashed #ddd; }
        .nomor { width: 6mm; font-weight: bold; text-align: right; font-size: 7.8pt; flex-shrink: 0; }
        .opsi-wrap { display: flex; gap: 1.4mm; align-items: center; flex-wrap: nowrap; }
        .bulatan { width: 4mm; height: 4mm; border: 1.1px solid #000; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 5.8pt; font-weight: bold; }
        .kotak-pgk { width: 4mm; height: 4mm; border: 1.1px solid #000; border-radius: 0.8mm; display: inline-flex; align-items: center; justify-content: center; font-size: 5.8pt; font-weight: bold; }
        .kotak-bs { width: 4.6mm; height: 4.2mm; border: 1.1px solid #000; border-radius: 0.8mm; display: inline-flex; align-items: center; justify-content: center; font-size: 6pt; font-weight: bold; }
        .sub-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.5mm 3mm; }
        .kartu-sub { border: 1px solid #000; padding: 1.2mm 2mm; font-size: 7.5pt; break-inside: avoid; }
        .kartu-sub-judul { font-weight: bold; margin-bottom: 0.8mm; }
        .sub-baris { display: flex; align-items: center; gap: 1.5mm; padding: 0.5mm 0; }
        .esai-box { margin-top: 2.5mm; border: 1px solid #000; padding: 2mm 2.5mm; break-inside: avoid; }
        .esai-box h3 { margin: 0 0 1.5mm; font-size: 8pt; text-transform: uppercase; }
        .esai-item { margin-bottom: 1.5mm; font-size: 8pt; }
        .esai-item:last-child { margin-bottom: 0; }
        .esai-baris { display: flex; align-items: flex-end; gap: 2mm; }
        .esai-no { font-weight: bold; min-width: 11mm; }
        .esai-garis { flex: 1; border-bottom: 0.8px dotted #000; height: 4.5mm; }
        .esai-garis-lanjutan { margin-left: 13mm; border-bottom: 0.8px dotted #000; height: 4.5mm; }
        @media print { .tanpa-cetak { display: none !important; } }
    </style>
</head>
<body>
    <div class="tanpa-cetak">
        <button type="button" onclick="window.print()">Cetak Lembar Jawaban Siswa</button>
        Gunakan kertas A4, skala 100%, margin Narrow/Minimum. Hitamkan bulatan/kotak dengan pensil 2B atau pulpen hitam.
    </div>

    @foreach ($daftarPaket as $kodePaket)
        <div class="lembar-ljk">
            <div class="marker tl"></div>
            <div class="marker tr"></div>
            <div class="marker bl"></div>
            <div class="marker br"></div>

            <div class="header">
                <h1>Lembar Jawaban Siswa · {{ $ujian->nama }}</h1>
                <table class="identitas">
                    <tr>
                        <td style="width: 24mm;">Nama Siswa</td><td>: <span class="isian-garis"></span></td>
                        <td style="width: 26mm;">Mata Pelajaran</td><td>: <strong>{{ $ujian->mataPelajaran->nama }}</strong></td>
                    </tr>
                    <tr>
                        <td>Kelas</td><td>: <span class="isian-garis" style="min-width: 24mm;"></span> (Tingkat {{ $tingkatLabel }})</td>
                        <td>Paket Soal</td><td>: <strong>Paket {{ $kodePaket }}</strong></td>
                    </tr>
                </table>
            </div>

            @if ($pg->isNotEmpty() || $pgKompleks->isNotEmpty())
                <div class="blok-objektif">
                    @if ($pg->isNotEmpty())
                        @php $perKolomPg = max(1, (int) ceil($pg->count() / $kolomPg)); @endphp
                        <div style="grid-column: span {{ $kolomPg }};">
                            <div class="seksi-judul" style="margin-top: 0;">Pilihan Ganda (○)</div>
                            <div class="kolom-grup-inner" style="grid-template-columns: repeat({{ $kolomPg }}, minmax(0, 1fr));">
                                @foreach ($pg->chunk($perKolomPg) as $potongan)
                                    <div class="kolom-vertikal">
                                        @foreach ($potongan as $item)
                                            @php $maksOpsi = max(2, min(5, (int) ($item['jumlah_opsi'] ?? 4))); @endphp
                                            <div class="baris">
                                                <span class="nomor">{{ $item['nomor'] }}.</span>
                                                <div class="opsi-wrap">
                                                    @for ($o = 0; $o < $maksOpsi; $o++)
                                                        <span class="bulatan">{{ $huruf[$o] }}</span>
                                                    @endfor
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($pgKompleks->isNotEmpty())
                        @php $perKolomPgk = max(1, (int) ceil($pgKompleks->count() / $kolomPgk)); @endphp
                        <div style="grid-column: span {{ $kolomPgk }};">
                            <div class="seksi-judul" style="margin-top: 0;">PG Kompleks (☐)</div>
                            <div class="kolom-grup-inner" style="grid-template-columns: repeat({{ $kolomPgk }}, minmax(0, 1fr));">
                                @foreach ($pgKompleks->chunk($perKolomPgk) as $potongan)
                                    <div class="kolom-vertikal">
                                        @foreach ($potongan as $item)
                                            @php $maksOpsi = max(2, min(5, (int) ($item['jumlah_opsi'] ?? 4))); @endphp
                                            <div class="baris">
                                                <span class="nomor">{{ $item['nomor'] }}.</span>
                                                <div class="opsi-wrap">
                                                    @for ($o = 0; $o < $maksOpsi; $o++)
                                                        <span class="kotak-pgk">{{ $huruf[$o] }}</span>
                                                    @endfor
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            @if ($benarSalah->isNotEmpty())
                <div class="seksi-judul">Benar / Salah</div>
                <div class="sub-grid">
                    @foreach ($benarSalah as $item)
                        @php $jumlahPernyataan = max(1, (int) ($item['jumlah_opsi'] ?? 1)); @endphp
                        <div class="kartu-sub">
                            <div class="kartu-sub-judul">No. {{ $item['nomor'] }}</div>
                            @for ($r = 0; $r < $jumlahPernyataan; $r++)
                                <div class="sub-baris">
                                    <span>{{ chr(97 + $r) }}.</span>
                                    <span class="kotak-bs">B</span>
                                    <span class="kotak-bs">S</span>
                                </div>
                            @endfor
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($menjodohkan->isNotEmpty())
                <div class="seksi-judul">Menjodohkan (Hitamkan pasangan yang sesuai)</div>
                <div class="sub-grid">
                    @foreach ($menjodohkan as $item)
                        @php
                            $jumlahKiri = max(1, (int) ($item['jumlah_opsi'] ?? 3));
                            $jumlahKanan = max(2, min(6, (int) ($item['jumlah_kanan'] ?? $jumlahKiri)));
                        @endphp
                        <div class="kartu-sub">
                            <div class="kartu-sub-judul">No. {{ $item['nomor'] }}</div>
                            @for ($r = 0; $r < $jumlahKiri; $r++)
                                <div class="sub-baris">
                                    <span>{{ $r + 1 }}.</span>
                                    @for ($k = 0; $k < $jumlahKanan; $k++)
                                        <span class="bulatan">{{ chr(65 + $k) }}</span>
                                    @endfor
                                </div>
                            @endfor
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($esai->isNotEmpty())
                @php $barisTambahan = $esai->count() <= 5 ? 2 : 1; @endphp
                <div class="esai-box">
                    <h3>Bagian Esai (Jawaban Siswa)</h3>
                    @foreach ($esai as $e)
                        <div class="esai-item">
                            <div class="esai-baris">
                                <span class="esai-no">No. {{ $e['nomor'] }}.</span>
                                <span class="esai-garis"></span>
                            </div>
                            @for ($l = 0; $l < $barisTambahan; $l++)
                                <div class="esai-garis-lanjutan"></div>
                            @endfor
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach

    <script>
        function rapikanSatuHalamanLjk() {
            var batasPx = 282 * (96 / 25.4);
            document.querySelectorAll('.lembar-ljk').forEach(function (el) {
                el.style.zoom = '1';
                if (el.scrollHeight > batasPx) {
                    var skala = Math.max(0.72, Math.floor((batasPx / el.scrollHeight) * 100) / 100);
                    el.style.zoom = String(skala);
                }
            });
        }

        window.addEventListener('load', rapikanSatuHalamanLjk);
        window.addEventListener('beforeprint', rapikanSatuHalamanLjk);
    </script>
</body>
</html>
