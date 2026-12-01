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
        @page { size: A4 portrait; margin: 8mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; color: #000; margin: 0; }
        .tanpa-cetak { position: sticky; top: 0; background: #fffbe6; border-bottom: 1px solid #e5d9a8; padding: 8px 12px; font-size: 12px; z-index: 10; }
        .lembar-ljk { position: relative; width: 192mm; min-height: 274mm; margin: 0 auto; padding: 7mm; box-sizing: border-box; page-break-after: always; }
        .lembar-ljk:last-child { page-break-after: auto; }
        .marker { position: absolute; width: 6mm; height: 6mm; background: #000; }
        .marker.tl { top: 2mm; left: 2mm; }
        .marker.tr { top: 2mm; right: 2mm; }
        .marker.bl { bottom: 2mm; left: 2mm; }
        .marker.br { bottom: 2mm; right: 2mm; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1.5px solid #000; padding-bottom: 3mm; margin-bottom: 3mm; }
        .identitas { flex: 1; }
        .identitas h1 { font-size: 11.5pt; margin: 0 0 2mm; text-transform: uppercase; }
        .identitas table { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        .identitas td { padding: 1px 4px 1px 0; }
        .qr-box { width: 24mm; text-align: center; margin-left: 4mm; }
        .qr-code { width: 22mm; height: 22mm; border: 1px solid #ccc; display: flex; align-items: center; justify-content: center; margin: 0 auto 1mm; }
        .qr-label { font-size: 7pt; font-family: monospace; }
        .seksi-judul { font-size: 8.5pt; font-weight: bold; margin: 3mm 0 1.5mm; text-transform: uppercase; }
        .grid-jawaban { display: grid; grid-template-columns: repeat(3, 1fr); gap: 2mm 5mm; }
        .baris { display: flex; align-items: center; gap: 2mm; padding: 1mm 0; border-bottom: 0.5px dashed #ddd; }
        .nomor { width: 7mm; font-weight: bold; text-align: right; font-size: 8.5pt; }
        .opsi-wrap { display: flex; gap: 2mm; align-items: center; flex-wrap: wrap; }
        .bulatan { width: 4.5mm; height: 4.5mm; border: 1.2px solid #000; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 6.5pt; font-weight: bold; }
        .kotak-pgk { width: 4.5mm; height: 4.5mm; border: 1.2px solid #000; border-radius: 0.8mm; display: inline-flex; align-items: center; justify-content: center; font-size: 6.5pt; font-weight: bold; }
        .kotak-bs { width: 5mm; height: 4.5mm; border: 1.2px solid #000; border-radius: 1mm; display: inline-flex; align-items: center; justify-content: center; font-size: 6.5pt; font-weight: bold; }
        .sub-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 2.5mm 5mm; }
        .kartu-sub { border: 1px solid #000; padding: 2mm 3mm; font-size: 8pt; }
        .kartu-sub-judul { font-weight: bold; margin-bottom: 1.5mm; }
        .sub-baris { display: flex; align-items: center; gap: 2mm; padding: 0.8mm 0; }
        .esai-box { margin-top: 4mm; border: 1px solid #000; padding: 2.5mm 3mm; }
        .esai-box h3 { margin: 0 0 2mm; font-size: 8.5pt; text-transform: uppercase; }
        .esai-grid { display: flex; flex-wrap: wrap; gap: 3mm; }
        .esai-item { border: 1px solid #000; padding: 1.5mm 3mm; min-width: 24mm; font-size: 8pt; }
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
                    <h3>Bagian Esai (Diisi / Diskor Guru)</h3>
                    <div class="esai-grid">
                        @foreach ($esai as $e)
                            <div class="esai-item">No. {{ $e['nomor'] }} &nbsp; Skor: _____ / {{ $e['bobot'] ?? 5 }}</div>
                        @endforeach
                    </div>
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
    </script>
</body>
</html>
