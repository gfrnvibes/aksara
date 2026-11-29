<?php

namespace App\Services\AI;

use App\Services\Gemini\KlienGemini;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

class PenyusunPengumumanGemini
{
    public function __construct(protected KlienGemini $klien) {}

    /**
     * @return array{judul: string, isi: string}
     */
    public function susun(int $userId, string $prompt, string $tujuan = 'semua'): array
    {
        if (! KlienGemini::aktif()) {
            throw new RuntimeException('Gemini AI belum dikonfigurasi.');
        }

        if (blank($prompt)) {
            throw new RuntimeException('Tuliskan instruksi atau poin pengumuman terlebih dahulu.');
        }

        $limit = 'pengumuman-ai-user:'.$userId;
        if (RateLimiter::tooManyAttempts($limit, 15)) {
            throw new RuntimeException('Batas 15 permintaan AI per 10 menit tercapai. Coba lagi beberapa saat.');
        }
        RateLimiter::hit($limit, 600);

        $sasaran = match ($tujuan) {
            'guru' => 'Guru dan Tenaga Kependidikan (GTK)',
            'siswa' => 'Siswa dan Orang Tua / Wali Murid',
            default => 'Seluruh Warga Madrasah (Guru, Siswa, dan Orang Tua)',
        };

        $instruksi = 'Anda adalah staf tata usaha / humas madrasah yang ahli menyusun pengumuman resmi. '
            ."Susunlah pengumuman berbahasa Indonesia yang sopan, jelas, dan informatif untuk sasaran: {$sasaran}. "
            .'Jangan mengarang tanggal, jam, atau nama yang tidak ada di instruksi pengguna. '
            .'Kembalikan HANYA JSON valid tanpa markdown dengan format: {"judul": "...", "isi": "..."}.';

        $raw = trim($this->klien->hasilkan(
            $instruksi,
            $prompt,
            ['temperature' => 0.5, 'maxOutputTokens' => 768],
            max(30, (int) config('services.gemini.timeout', 30)),
        ));

        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw) ?? $raw;
        $decoded = json_decode(trim($clean), true);

        if (is_array($decoded) && isset($decoded['judul'], $decoded['isi'])) {
            return [
                'judul' => trim((string) $decoded['judul']),
                'isi' => trim((string) $decoded['isi']),
            ];
        }

        return [
            'judul' => 'Pengumuman Madrasah',
            'isi' => trim(strip_tags($raw)),
        ];
    }
}
