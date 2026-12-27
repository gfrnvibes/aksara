<?php

namespace App\Filament\Ujian\Widgets;

use App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource;
use App\Filament\Ujian\Resources\Soals\SoalResource;
use App\Filament\Ujian\Resources\Ujians\UjianResource;
use Filament\Widgets\Widget;

class AlurKerjaUjian extends Widget
{
    protected static ?int $sort = -5;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.ujian.widgets.alur-kerja-ujian';

    /**
     * @return list<array{nomor: string, judul: string, keterangan: string, aksi_label: string, aksi_url: string, sekunder_label: string|null, sekunder_url: string|null, ikon: string}>
     */
    public function langkah(): array
    {
        return [
            [
                'nomor' => 'Langkah 1',
                'judul' => 'Siapkan Soal di Bank Soal',
                'keterangan' => 'Pilih Mapel & Kelas, lalu buat soal manual atau gunakan AI Gemini untuk menyusun soal cepat.',
                'aksi_label' => 'Buka Bank Soal',
                'aksi_url' => SoalResource::getUrl(),
                'sekunder_label' => null,
                'sekunder_url' => null,
                'ikon' => 'heroicon-o-sparkles',
            ],
            [
                'nomor' => 'Langkah 2',
                'judul' => 'Susun & Cetak Ujian',
                'keterangan' => 'Tarik soal otomatis dari Bank Soal, lalu cetak Naskah Soal, Lembar Jawaban Siswa, Kunci, dan Kisi-kisi.',
                'aksi_label' => 'Daftar Ujian',
                'aksi_url' => UjianResource::getUrl(),
                'sekunder_label' => 'Buat Ujian Baru',
                'sekunder_url' => UjianResource::getUrl('create'),
                'ikon' => 'heroicon-o-printer',
            ],
            [
                'nomor' => 'Langkah 3',
                'judul' => 'Administrasi, Pelaksanaan & Laporan',
                'keterangan' => 'Kelola Kartu, Denah, Jadwal Pengawas, Berita Acara, Input Nilai, hingga Laporan Pelaksanaan Ujian.',
                'aksi_label' => 'Perangkat & Denah',
                'aksi_url' => KegiatanUjianResource::getUrl(),
                'sekunder_label' => 'Input Nilai',
                'sekunder_url' => UjianResource::getUrl(),
                'ikon' => 'heroicon-o-clipboard-document-check',
            ],
        ];
    }
}
