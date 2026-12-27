@php
    /** @var \App\Models\KegiatanUjian $kegiatan */
    /** @var array<string, mixed> $kop */
    $namaMadrasah = strtoupper((string) ($kop['nama'] ?? config('sekolah.nama', 'Madrasah')));
    $alamatMadrasah = (string) ($kop['alamat'] ?? '');
    $semester = $kegiatan->semester->getLabel();
    $namaKepala = $kegiatan->tahunAjaran->kepala_madrasah ?: ($kegiatan->penandaTangan?->nama ?? '________________');
    $nipKepala = $kegiatan->tahunAjaran->nip_kepala_madrasah ?: $kegiatan->penandaTangan?->nip;
    $ketua = $kegiatan->ketuaPanitia;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} - {{ $kegiatan->nama }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #111; margin: 0; padding: 0; background: #f3f4f6; }
        .toolbar { position: sticky; top: 0; z-index: 10; background: #111827; color: #fff; padding: 8px 16px; display: flex; align-items: center; justify-content: space-between; font-size: 13px; }
        .toolbar button { background: #10b981; color: #fff; border: 0; border-radius: 6px; padding: 6px 14px; font-weight: 600; cursor: pointer; }
        .sheet { width: 210mm; min-height: 297mm; margin: 12px auto; background: #fff; padding: 12mm; box-shadow: 0 2px 8px rgba(0, 0, 0, .08); page-break-after: always; }
        .sheet:last-child { page-break-after: auto; }
        .kop { border-bottom: 3px double #111; padding-bottom: 6px; margin-bottom: 10px; text-align: center; }
        .kop-instansi { font-size: 10pt; font-weight: 600; letter-spacing: .03em; }
        .kop-nama { font-size: 13pt; font-weight: 700; }
        .kop-alamat { font-size: 8.5pt; color: #374151; }
        .doc-title { text-align: center; font-size: 12pt; font-weight: 700; text-transform: uppercase; margin: 8px 0 2px; }
        .doc-sub { text-align: center; font-size: 9.5pt; color: #374151; margin-bottom: 10px; }
        table.tbl { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 9pt; }
        table.tbl th, table.tbl td { border: 1px solid #374151; padding: 5px 7px; vertical-align: top; }
        table.tbl th { background: #f3f4f6; font-weight: 700; text-align: left; }
        .ttd-grid { display: flex; justify-content: space-between; margin-top: 20px; font-size: 9.5pt; }
        .ttd-box { width: 42%; text-align: center; }
        .ttd-space { height: 52px; }
        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 10px 0; }
        .kpi-box { border: 1px solid #d1d5db; border-radius: 6px; padding: 8px; text-align: center; }
        .kpi-label { font-size: 8pt; color: #4b5563; text-transform: uppercase; }
        .kpi-val { font-size: 14pt; font-weight: 700; margin-top: 2px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <span>{{ $judul }} — {{ $kegiatan->nama }}</span>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    {{ $slot }}
</body>
</html>
