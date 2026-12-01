@php
    /** @var \App\Models\Ujian $ujian */
    /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\PesertaUjian> $peserta */
    /** @var \Illuminate\Support\Collection<int, \App\Models\PenempatanUjian> $penempatan */
    use App\Enums\JenisSoal;
    use App\Services\Cbt\NaskahUjian;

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

    $pgDanKompleks = collect($struktur)->filter(fn (array $s): bool => in_array($s['jenis'] ?? 'pg', [JenisSoal::PilihanGanda->value, JenisSoal::PgKompleks->value], true))->values();
    $benarSalah = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::BenarSalah->value)->values();
    $menjodohkan = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::Menjodohkan->value)->values();
    $esai = collect($struktur)->filter(fn (array $s): bool => ($s['jenis'] ?? '') === JenisSoal::Esai->value)->values();
    $huruf = ['A', 'B', 'C', 'D', 'E'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>LJK Standar Aksara · {{ $ujian->nama }}</title>
    <style>
        @page { size: A4 portrait; margin: 6mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5pt; color: #000; margin: 0; }
        .tanpa-cetak { position: sticky; top: 0; background: #fffbe6; border-bottom: 1px solid #e5d9a8; padding: 8px 12px; font-size: 12px; z-index: 10; }
        .lembar-ljk { position: relative; width: 196mm; min-height: 280mm; margin: 0 auto; padding: 5mm 6mm; box-sizing: border-box; page-break-after: always; }
        .lembar-ljk:last-child { page-break-after: auto; }
        .marker { position: absolute; width: 5.5mm; height: 5.5mm; background: #000; }
        .marker.tl { top: 1.5mm; left: 1.5mm; }
        .marker.tr { top: 1.5mm; right: 1.5mm; }
        .marker.bl { bottom: 1.5mm; left: 1.5mm; }
        .marker.br { bottom: 1.5mm; right: 1.5mm; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1.5px solid #000; padding-bottom: 2mm; margin-bottom: 2mm; }
        .identitas { flex: 1; }
        .identitas h1 { font-size: 11pt; margin: 0 0 1.5mm; text-transform: uppercase; }
        .identitas table { width: 100%; border-collapse: collapse; font-size: 8pt; }
        .identitas td { padding: 0.5px 4px 0.5px 0; }
        .qr-box { width: 22mm; text-align: center; margin-left: 3mm; }
        .qr-code { width: 20mm; height: 20mm; border: 1px solid #ccc; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.5mm; }
        .qr-label { font-size: 6.5pt; font-family: monospace; }
        .seksi-judul { font-size: 8pt; font-weight: bold; margin: 2mm 0 1mm; text-transform: uppercase; }
        .grid-jawaban { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1mm 4mm; }
        .baris { display: flex; align-items: center; gap: 1.5mm; padding: 0.6mm 0; border-bottom: 0.5px dashed #ddd; }
        .nomor { width: 6.5mm; font-weight: bold; text-align: right; font-size: 8pt; }
        .opsi-wrap { display: flex; gap: 1.8mm; align-items: center; flex-wrap: wrap; }
        .bulatan { width: 4.2mm; height: 4.2mm; border: 1.1px solid #000; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 6pt; font-weight: bold; }
        .kotak-pgk { width: 4.2mm; height: 4.2mm; border: 1.1px solid #000; border-radius: 0.8mm; display: inline-flex; align-items: center; justify-content: center; font-size: 6pt; font-weight: bold; }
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
    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
</head>
<body>
    <div class="tanpa-cetak">
        <button type="button" onclick="window.print()">Cetak LJK Standar Aksara</button>
        Gunakan kertas A4, skala 100%, tanpa margin tambahan browser. Hitamkan bulatan/kotak dengan pensil 2B atau pulpen hitam.
    </div>

    @foreach ($peserta as $p)
        @php
            $noPeserta = $penempatan[$p->siswa_id]->nomor_peserta ?? $p->siswa->nis;
            $payloadQr = json_encode(['u' => $ujian->id, 's' => $p->siswa_id, 'p' => $p->paket, 'n' => $noPeserta]);
        @endphp
        <div class="lembar-ljk">
            <div class="marker tl"></div>
            <div class="marker tr"></div>
            <div class="marker bl"></div>
            <div class="marker br"></div>

            <div class="header">
                <div class="identitas">
                    <h1>Lembar Jawaban Komputer (LJK) · {{ $ujian->nama }}</h1>
                    <table>
                        <tr>
                            <td style="width: 26mm;">Mata Pelajaran</td><td>: <strong>{{ $ujian->mataPelajaran->nama }}</strong></td>
                            <td style="width: 24mm;">No. Peserta</td><td>: <strong>{{ $noPeserta }}</strong></td>
                        </tr>
                        <tr>
                            <td>Nama Siswa</td><td>: <strong>{{ $p->siswa->nama_lengkap }}</strong></td>
                            <td>Kelas / Paket</td><td>: {{ $p->kelas->nama ?? '-' }} / Paket {{ $p->paket }}</td>
                        </tr>
                    </table>
                </div>
                <div class="qr-box">
                    <div class="qr-code" data-qr="{{ $payloadQr }}"></div>
                    <div class="qr-label">{{ $ujian->id }}-{{ $p->siswa_id }}-{{ $p->paket }}</div>
                </div>
            </div>

            @if ($pgDanKompleks->isNotEmpty())
                <div class="seksi-judul">Pilihan Ganda &amp; PG Kompleks (○ Pilih 1 · ☐ Boleh lebih dari 1)</div>
                <div class="grid-jawaban">
                    @foreach ($pgDanKompleks as $item)
                        @php
                            $jenis = $item['jenis'] ?? 'pg';
                            $maksOpsi = max(2, min(5, (int) ($item['jumlah_opsi'] ?? 4)));
                            $kelasBentuk = $jenis === JenisSoal::PgKompleks->value ? 'kotak-pgk' : 'bulatan';
                        @endphp
                        <div class="baris">
                            <span class="nomor">{{ $item['nomor'] }}.</span>
                            <div class="opsi-wrap">
                                @for ($o = 0; $o < $maksOpsi; $o++)
                                    <span class="{{ $kelasBentuk }}">{{ $huruf[$o] }}</span>
                                @endfor
                            </div>
                        </div>
                    @endforeach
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
                <div class="esai-box">
                    <h3>Bagian Esai (Jawaban Siswa)</h3>
                    @foreach ($esai as $e)
                        <div class="esai-item">
                            <div class="esai-baris">
                                <span class="esai-no">No. {{ $e['nomor'] }}.</span>
                                <span class="esai-garis"></span>
                            </div>
                            <div class="esai-garis-lanjutan"></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach

    <script>
        document.querySelectorAll('.qr-code[data-qr]').forEach(function (el) {
            if (typeof qrcode === 'function') {
                var qr = qrcode(0, 'M');
                qr.addData(el.getAttribute('data-qr'));
                qr.make();
                el.innerHTML = qr.createSvgTag(2, 0);
            } else {
                el.textContent = el.getAttribute('data-qr');
            }
        });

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
