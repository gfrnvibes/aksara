<?php

namespace App\Services\Ppdb;

use App\Models\TahunAjaran;
use App\Services\Surat\PengaturanKop;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Section;
use RuntimeException;

/**
 * Generates printable blank SPMB registration form templates in PDF and Word (.docx)
 * using the active KOP Surat configuration.
 */
class PembuatTemplateFormulirSpmb
{
    /**
     * @return array<string, mixed>
     */
    public function kop(): array
    {
        return PengaturanKop::untuk('surat_keluar');
    }

    public function tahunAjaran(): ?TahunAjaran
    {
        return TahunAjaran::untukPpdb() ?? TahunAjaran::query()->where('is_aktif', true)->first();
    }

    public function namaFile(string $ekstensi): string
    {
        $tahun = $this->tahunAjaran()?->nama;
        $slug = filled($tahun) ? Str::slug("formulir-pendaftaran-spmb-{$tahun}") : 'formulir-pendaftaran-spmb';

        return "{$slug}.{$ekstensi}";
    }

    public function pdf(): string
    {
        return Pdf::loadView('cetak.formulir-spmb', [
            'kop' => $this->kop(),
            'tahunAjaran' => $this->tahunAjaran(),
            'tempat' => (string) config('sekolah.tempat_tanda_tangan', 'Cisurupan'),
        ])->setPaper('a4', 'portrait')->output();
    }

    /**
     * Generate the Word (.docx) template and return its raw binary contents.
     */
    public function docx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Times New Roman');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'paperSize' => 'A4',
            'orientation' => Section::ORIENTATION_PORTRAIT,
            'marginTop' => (int) round(Converter::cmToTwip(1.2)),
            'marginBottom' => (int) round(Converter::cmToTwip(1.2)),
            'marginLeft' => (int) round(Converter::cmToTwip(1.6)),
            'marginRight' => (int) round(Converter::cmToTwip(1.6)),
        ]);

        // Usable width on A4 (210mm - 32mm margins = 178mm)
        $lebarKontenTwip = (int) round(Converter::cmToTwip(17.8));

        /** @var list<string> $tempFiles */
        $tempFiles = [];

        $outputPath = tempnam(sys_get_temp_dir(), 'spmb-form-');
        if ($outputPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk formulir Word SPMB.');
        }
        $docxPath = $outputPath.'.docx';
        @unlink($outputPath);
        $tempFiles[] = $docxPath;

        try {
            $this->tambahkanKop($section, $this->kop(), $lebarKontenTwip, $tempFiles);
            $this->tambahkanJudul($section, $this->tahunAjaran());
            $this->tambahkanBagianIsian($section, $lebarKontenTwip);
            $this->tambahkanTandaTangan($section, $lebarKontenTwip);

            IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

            $bytes = file_get_contents($docxPath);
            if ($bytes === false) {
                throw new RuntimeException('Gagal membaca file Word formulir SPMB.');
            }

            return $bytes;
        } finally {
            foreach ($tempFiles as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $kop
     * @param  list<string>  $tempFiles
     */
    protected function tambahkanKop(\PhpOffice\PhpWord\Element\Section $section, array $kop, int $lebarKontenTwip, array &$tempFiles): void
    {
        $kop = [...PengaturanKop::bawaan(), ...$kop];
        $garis = match ($kop['garis'] ?? 'double') {
            'none' => null,
            'solid' => ['borderBottomSize' => 12, 'borderBottomColor' => '000000', 'borderBottomStyle' => 'single'],
            default => ['borderBottomSize' => 18, 'borderBottomColor' => '000000', 'borderBottomStyle' => 'double'],
        };

        $perataan = match ($kop['perataan'] ?? 'center') {
            'left' => Jc::LEFT,
            'right' => Jc::RIGHT,
            default => Jc::CENTER,
        };

        if (($kop['legacy'] ?? false) === true) {
            $table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 0]);
            $row = $table->addRow();
            $cell = $row->addCell($lebarKontenTwip, $garis ?? []);
            $cell->addText((string) ($kop['instansi'] ?? ''), ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
            $cell->addText(Str::upper((string) ($kop['nama'] ?? '')), ['bold' => true, 'size' => 15], ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
            if (filled($kop['alamat'] ?? null)) {
                $cell->addText((string) $kop['alamat'], ['italic' => true, 'size' => 9], ['alignment' => Jc::CENTER, 'spaceAfter' => 10]);
            }
            if (filled($kop['wilayah'] ?? null)) {
                $cell->addText((string) $kop['wilayah'], ['italic' => true, 'size' => 9], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
            }
            $section->addTextBreak(1, ['size' => 4], ['spaceAfter' => 0]);

            return;
        }

        if (($kop['mode'] ?? 'terstruktur') === 'gambar') {
            $table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 0]);
            $row = $table->addRow();
            $cell = $row->addCell($lebarKontenTwip, $garis ?? []);
            $gambarPath = $this->siapkanGambarSementara($kop['gambar'] ?? null, $tempFiles);

            if ($gambarPath !== null) {
                $tinggiPt = (int) round(Converter::cmToPoint(((float) ($kop['tinggi_gambar_mm'] ?? 35)) / 10));
                $lebarPt = (int) round(Converter::cmToPoint(17.5));
                $dimensi = $this->hitungDimensiGambar($gambarPath, $lebarPt, $tinggiPt);
                $cell->addImage($gambarPath, [
                    'width' => $dimensi['width'],
                    'height' => $dimensi['height'],
                    'alignment' => $perataan,
                ]);
            } else {
                $cell->addText((string) ($kop['nama'] ?? config('sekolah.nama')), ['bold' => true, 'size' => 14], ['alignment' => $perataan]);
            }

            $section->addTextBreak(1, ['size' => 4], ['spaceAfter' => 0]);

            return;
        }

        $logoKiriPath = ($kop['tampilkan_logo_kiri'] ?? true) ? $this->siapkanGambarSementara($kop['logo_kiri'] ?? null, $tempFiles) : null;
        $logoKananPath = ($kop['tampilkan_logo_kanan'] ?? true) ? $this->siapkanGambarSementara($kop['logo_kanan'] ?? null, $tempFiles) : null;

        $lebarKiri = $logoKiriPath !== null ? (int) round(Converter::cmToTwip(((float) ($kop['logo_kiri_mm'] ?? 22) + 4) / 10)) : 0;
        $lebarKanan = $logoKananPath !== null ? (int) round(Converter::cmToTwip(((float) ($kop['logo_kanan_mm'] ?? 22) + 4) / 10)) : 0;
        $lebarTengah = $lebarKontenTwip - $lebarKiri - $lebarKanan;

        $table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 0]);
        $row = $table->addRow();
        $cellStyle = [...($garis ?? []), 'valign' => 'center'];

        if ($logoKiriPath !== null) {
            $cellKiri = $row->addCell($lebarKiri, $cellStyle);
            $sisiPt = (int) round(Converter::cmToPoint(((float) ($kop['logo_kiri_mm'] ?? 22)) / 10));
            $dimensi = $this->hitungDimensiGambar($logoKiriPath, $sisiPt, $sisiPt);
            $cellKiri->addImage($logoKiriPath, [
                'width' => $dimensi['width'],
                'height' => $dimensi['height'],
                'alignment' => Jc::LEFT,
            ]);
        }

        $cellTengah = $row->addCell($lebarTengah, $cellStyle);
        $ukuranHuruf = (float) ($kop['ukuran_huruf'] ?? 10);
        $ukuranNama = (float) ($kop['ukuran_nama'] ?? 16);
        $pStyle = ['alignment' => $perataan, 'spaceAfter' => 15, 'spaceBefore' => 0];

        if (filled($kop['instansi'] ?? null)) {
            $cellTengah->addText((string) $kop['instansi'], ['bold' => true, 'size' => $ukuranHuruf], $pStyle);
        }
        $cellTengah->addText((string) ($kop['nama'] ?? ''), ['bold' => true, 'size' => $ukuranNama], $pStyle);
        if (filled($kop['alamat'] ?? null)) {
            $cellTengah->addText(str_replace(["\r\n", "\n"], ' ', (string) $kop['alamat']), ['size' => $ukuranHuruf], $pStyle);
        }
        if (filled($kop['wilayah'] ?? null)) {
            $cellTengah->addText((string) $kop['wilayah'], ['size' => $ukuranHuruf], $pStyle);
        }
        if (filled($kop['telepon'] ?? null) || filled($kop['email'] ?? null)) {
            $kontak = (filled($kop['telepon'] ?? null) ? 'Telp. '.$kop['telepon'] : '')
                .(filled($kop['telepon'] ?? null) && filled($kop['email'] ?? null) ? ' · ' : '')
                .($kop['email'] ?? '');
            $cellTengah->addText($kontak, ['size' => $ukuranHuruf], $pStyle);
        }
        if (filled($kop['website'] ?? null)) {
            $cellTengah->addText((string) $kop['website'], ['size' => $ukuranHuruf], $pStyle);
        }
        if (filled($kop['npsn'] ?? null) || filled($kop['nsm'] ?? null)) {
            $kode = (filled($kop['npsn'] ?? null) ? 'NPSN: '.$kop['npsn'] : '')
                .(filled($kop['npsn'] ?? null) && filled($kop['nsm'] ?? null) ? ' · ' : '')
                .(filled($kop['nsm'] ?? null) ? 'NSM: '.$kop['nsm'] : '');
            $cellTengah->addText($kode, ['size' => $ukuranHuruf], [...$pStyle, 'spaceAfter' => 40]);
        }

        if ($logoKananPath !== null) {
            $cellKanan = $row->addCell($lebarKanan, $cellStyle);
            $sisiPt = (int) round(Converter::cmToPoint(((float) ($kop['logo_kanan_mm'] ?? 22)) / 10));
            $dimensi = $this->hitungDimensiGambar($logoKananPath, $sisiPt, $sisiPt);
            $cellKanan->addImage($logoKananPath, [
                'width' => $dimensi['width'],
                'height' => $dimensi['height'],
                'alignment' => Jc::RIGHT,
            ]);
        }

        $section->addTextBreak(1, ['size' => 4], ['spaceAfter' => 0]);
    }

    protected function tambahkanJudul(\PhpOffice\PhpWord\Element\Section $section, ?TahunAjaran $tahunAjaran): void
    {
        $section->addText('FORMULIR PENDAFTARAN PESERTA DIDIK BARU (SPMB)', ['bold' => true, 'size' => 12, 'underline' => 'single'], ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
        $labelTahun = $tahunAjaran ? "Tahun Ajaran {$tahunAjaran->nama}" : 'Tahun Ajaran ............ / ............';
        $section->addText($labelTahun, ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 100]);
    }

    protected function tambahkanBagianIsian(\PhpOffice\PhpWord\Element\Section $section, int $lebarKontenTwip): void
    {
        $bagian = [
            'A. IDENTITAS CALON MURID' => [
                ['Nama Lengkap', '................................................................................................'],
                ['NISN (10 digit)', '................................................................................................'],
                ['NIK (16 digit)', '................................................................................................'],
                ['Tempat, Tanggal Lahir', '...................................................., ........ / ........ / ............'],
                ['Jenis Kelamin', '[  ] Laki-laki          [  ] Perempuan'],
                ['Agama', '[  ] Islam   [  ] Kristen   [  ] Katolik   [  ] Hindu   [  ] Buddha   [  ] Konghucu'],
                ['Asal Sekolah (SD/MI)', '................................................................................................'],
            ],
            'B. ALAMAT & KONTAK' => [
                ['Alamat Lengkap', '................................................................................................'],
                ['', '................................................................................................'],
                ['No. HP / WhatsApp', '................................................................................................'],
                ['Nomor KIP / PIP (bila ada)', '................................................................................................'],
            ],
            'C. DATA ORANG TUA / WALI' => [
                ['Nama Ayah Kandung', '................................................................................................'],
                ['Nama Ibu Kandung', '................................................................................................'],
                ['Nama Wali (bila bersama wali)', '................................................................................................'],
            ],
        ];

        $lebarNo = (int) round($lebarKontenTwip * 0.05);
        $lebarLabel = (int) round($lebarKontenTwip * 0.30);
        $lebarTitikDua = (int) round($lebarKontenTwip * 0.03);
        $lebarIsi = $lebarKontenTwip - $lebarNo - $lebarLabel - $lebarTitikDua;

        foreach ($bagian as $judulBagian => $baris) {
            $section->addText($judulBagian, ['bold' => true, 'size' => 10], ['spaceBefore' => 40, 'spaceAfter' => 30]);
            $table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMarginTop' => 25, 'cellMarginBottom' => 25, 'cellMarginLeft' => 15, 'cellMarginRight' => 15]);
            $nomor = 1;
            foreach ($baris as [$label, $isian]) {
                $row = $table->addRow();
                $tampilNomor = $label !== '' ? ($nomor++.'.') : '';
                $row->addCell($lebarNo)->addText($tampilNomor, ['size' => 9.5], ['spaceAfter' => 0]);
                $row->addCell($lebarLabel)->addText($label, ['size' => 9.5], ['spaceAfter' => 0]);
                $row->addCell($lebarTitikDua)->addText($label !== '' ? ':' : '', ['size' => 9.5], ['spaceAfter' => 0]);
                $row->addCell($lebarIsi)->addText($isian, ['size' => 9.5], ['spaceAfter' => 0]);
            }
        }
    }

    protected function tambahkanTandaTangan(\PhpOffice\PhpWord\Element\Section $section, int $lebarKontenTwip): void
    {
        $tempat = (string) config('sekolah.tempat_tanda_tangan', 'Cisurupan');
        $section->addTextBreak(1, ['size' => 4], ['spaceAfter' => 0]);

        $table = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 20]);
        $row = $table->addRow();
        $lebarKolom = (int) round($lebarKontenTwip / 2);

        $kiri = $row->addCell($lebarKolom);
        $kiri->addText('Mengetahui,', ['size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 10]);
        $kiri->addText('Orang Tua / Wali Calon Murid', ['size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 500]);
        $kiri->addText('( .................................................. )', ['size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);

        $kanan = $row->addCell($lebarKolom);
        $kanan->addText("{$tempat}, ................................. 20......", ['size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 10]);
        $kanan->addText('Calon Murid / Pendaftar', ['size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 500]);
        $kanan->addText('( .................................................. )', ['size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
    }

    /**
     * @param  list<string>  $tempFiles
     */
    protected function siapkanGambarSementara(mixed $path, array &$tempFiles): ?string
    {
        if (is_array($path)) {
            $path = array_values($path)[0] ?? null;
        }

        if (! is_string($path) || ! str_starts_with($path, 'kop-surat/') || str_contains($path, '..') || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $bytes = Storage::disk('public')->get($path);
        if (! is_string($bytes) || strlen($bytes) > 2 * 1024 * 1024) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info['mime'], ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        $ext = $info['mime'] === 'image/png' ? 'png' : 'jpg';
        $tmp = tempnam(sys_get_temp_dir(), 'spmb-kop-');
        if ($tmp === false) {
            return null;
        }

        $gambarPath = "{$tmp}.{$ext}";
        @unlink($tmp);
        file_put_contents($gambarPath, $bytes);
        $tempFiles[] = $gambarPath;

        return $gambarPath;
    }

    /**
     * @return array{width: int, height: int}
     */
    protected function hitungDimensiGambar(string $path, int $maksLebarPt, int $maksTinggiPt): array
    {
        $info = @getimagesize($path);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            return ['width' => $maksLebarPt, 'height' => $maksTinggiPt];
        }

        $rasio = min($maksLebarPt / $info[0], $maksTinggiPt / $info[1]);

        return [
            'width' => max(10, (int) round($info[0] * $rasio)),
            'height' => max(10, (int) round($info[1] * $rasio)),
        ];
    }
}
