<?php

namespace App\Services\Cbt;

use App\Models\KegiatanUjian;
use App\Services\Gemini\KlienGemini;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

class PenyusunProgramKerjaUjianGemini
{
    public function __construct(protected KlienGemini $klien) {}

    public function templateBawaan(KegiatanUjian $kegiatan): string
    {
        $tahun = $kegiatan->tahunAjaran->nama ?? '-';
        $semester = $kegiatan->semester->getLabel();
        $rentang = $kegiatan->tanggal_mulai && $kegiatan->tanggal_selesai
            ? $kegiatan->tanggal_mulai->translatedFormat('d F Y').' s.d. '.$kegiatan->tanggal_selesai->translatedFormat('d F Y')
            : 'Sesuai kalender akademik madrasah';

        return <<<TEXT
A. LATAR BELAKANG
Evaluasi hasil belajar merupakan bagian penting dari proses pendidikan di madrasah untuk mengukur ketercapaian kompetensi peserta didik. Sehubungan dengan berakhirnya masa pembelajaran pada semester {$semester} Tahun Ajaran {$tahun}, madrasah menyelenggarakan {$kegiatan->nama} secara tertib, objektif, dan akuntabel.

B. TUJUAN KEGIATAN
1. Mengukur pencapaian kompetensi peserta didik sesuai standar kurikulum yang berlaku.
2. Memperoleh data objektif sebagai bahan penilaian rapor dan umpan balik perbaikan pembelajaran.
3. Menumbuhkan budaya jujur, disiplin, dan tanggung jawab pada peserta didik.

C. WAKTU & TEMPAT PELAKSANAAN
- Waktu Pelaksanaan: {$rentang}
- Tempat: Ruang Ujian Madrasah

D. TAHAPAN KERJA PANITIA
1. Tahap Persiapan (Pra-Ujian): Pendataan peserta, pemetaan ruang & nomor peserta, penyusunan naskah soal/LJK, jadwal pengawas, tata tertib, dan label ruang.
2. Tahap Pelaksanaan: Serah terima naskah soal & LJK, pengawasan ruang ujian, pengisian berita acara, daftar hadir, dan buku tamu/monitoring.
3. Tahap Penyelesaian (Pasca-Ujian): Koreksi/scan lembar jawaban, analisis butir soal, rekap ketuntasan KKM, serta penyusunan laporan pelaksanaan ujian.

E. PENUTUP
Program kerja ini menjadi pedoman operasional panitia agar seluruh rangkaian {$kegiatan->nama} berjalan lancar dan dapat dipertanggungjawabkan.
TEXT;
    }

    public function susunDenganAi(int $userId, KegiatanUjian $kegiatan, ?string $catatanTambahan = null): string
    {
        if (! KlienGemini::aktif()) {
            throw new RuntimeException('Gemini AI belum dikonfigurasi (periksa GEMINI_API_KEY di .env).');
        }

        $limit = 'proker-ujian-ai:'.$userId;
        if (RateLimiter::tooManyAttempts($limit, 10)) {
            throw new RuntimeException('Batas 10 permintaan AI per 10 menit tercapai. Coba lagi beberapa saat.');
        }
        RateLimiter::hit($limit, 600);

        $kegiatan->loadMissing(['tahunAjaran', 'panitia.gtk']);

        $instruksi = 'Anda adalah sekretaris panitia ujian madrasah/sekolah di Indonesia. '
            .'Susunlah draf Program Kerja Panitia Ujian yang formal, terstruktur rapi dengan poin A sampai E '
            .'(A. Latar Belakang, B. Tujuan, C. Waktu & Sasaran, D. Rincian Tahapan Kerja Pra/Pelaksanaan/Pasca Ujian, E. Penutup). '
            .'Gunakan bahasa Indonesia baku tanpa markdown (# atau **).';

        $isi = json_encode(array_filter([
            'nama_kegiatan' => $kegiatan->nama,
            'tahun_ajaran' => $kegiatan->tahunAjaran->nama ?? null,
            'semester' => $kegiatan->semester->getLabel(),
            'tanggal_mulai' => $kegiatan->tanggal_mulai?->toDateString(),
            'tanggal_selesai' => $kegiatan->tanggal_selesai?->toDateString(),
            'jumlah_ruang' => $kegiatan->ruang()->count(),
            'jumlah_peserta' => $kegiatan->penempatan()->count(),
            'catatan_tambahan' => $catatanTambahan,
        ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $hasil = trim(strip_tags($this->klien->hasilkan($instruksi, $isi)));
        if ($hasil === '') {
            throw new RuntimeException('Gemini AI tidak mengembalikan draf program kerja.');
        }

        return $hasil;
    }
}
