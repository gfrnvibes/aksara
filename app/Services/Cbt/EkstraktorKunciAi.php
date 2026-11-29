<?php

namespace App\Services\Cbt;

use App\Enums\JenisSoal;
use App\Models\Ujian;
use App\Services\Gemini\KlienGemini;
use RuntimeException;

/**
 * Extracts draft answer keys from MGMP exam papers or key sheets, and provides a Vision AI fallback
 * for reading uncalibrated paper LJK sheets.
 */
class EkstraktorKunciAi
{
    protected const string INSTRUKSI_NASKAH = <<<'TEKS'
        Anda adalah asisten guru Madrasah Tsanawiyah (setingkat SMP) di Indonesia.
        Baca dokumen naskah soal ujian terlampir dan susun kunci jawaban untuk setiap nomor soal.

        Aturan format output JSON:
        - "butir": array berisi setiap soal yang ditemukan, urut berdasarkan nomor.
        - "nomor": integer nomor soal (1, 2, 3, ...).
        - "jenis": salah satu dari "pg", "pg_kompleks", "benar_salah", "menjodohkan", "esai".
        - "kunci":
          - untuk "pg": satu huruf kapital ("A", "B", "C", "D", atau "E").
          - untuk "pg_kompleks": gabungan huruf kapital urut abjad tanpa spasi (mis. "AC" atau "ABD").
          - untuk "benar_salah": deretan huruf "B" atau "S" sesuai jumlah pernyataan (mis. "BSB").
          - untuk "menjodohkan": deretan huruf pasangan kolom kanan sesuai urutan baris kiri (mis. "CABD").
          - untuk "esai": ringkasan kunci jawaban / kata kunci penilaian.
        - "jumlah_opsi": integer jumlah opsi/baris jika relevan (default 4 untuk PG, 0 untuk esai).
        - "catatan": alasan singkat atau tingkat keyakinan jika soal kurang jelas.
        TEKS;

    protected const string INSTRUKSI_KUNCI = <<<'TEKS'
        Anda adalah asisten koreksi ujian. Baca foto/dokumen lembar kunci jawaban terlampir dan ekstrak daftar nomor beserta kunci jawabannya ke dalam JSON yang rapi.
        Gunakan jenis "pg", "pg_kompleks", "benar_salah", "menjodohkan", atau "esai" sesuai bentuk kunci pada lembar tersebut.
        TEKS;

    protected const string INSTRUKSI_LJK = <<<'TEKS'
        Anda adalah pembaca Lembar Jawaban Komputer (LJK) berbasis visi.
        Baca foto LJK siswa terlampir dan ekstrak:
        - "nomor_peserta": string nomor peserta/NIS yang tertera atau dihitamkan (kosongkan jika tidak terbaca).
        - "nama_siswa": string nama siswa yang tertulis di LJK (kosongkan jika tidak terbaca).
        - "jawaban": array berisi { "nomor": integer, "nilai": string huruf yang dihitamkan/silang (mis. "A", "AC", "BSB", "CAB") atau "" jika kosong, "ragu": boolean true jika ganda/kurang jelas }.
        TEKS;

    public function __construct(protected KlienGemini $klien) {}

    /**
     * Extracts draft structure & answer key from an MGMP question paper (or answer key sheet).
     *
     * @param  list<array{mime_type: string, data: string}>  $lampiran
     * @return array{struktur_soal: list<array{nomor: int, jenis: string, bobot: int, jumlah_opsi: int}>, kunci_jawaban: array<int|string, string>, catatan: array<int|string, string>}
     */
    public function ekstrak(Ujian $ujian, array $lampiran, string $mode = 'naskah'): array
    {
        $instruksi = $mode === 'kunci' ? static::INSTRUKSI_KUNCI : static::INSTRUKSI_NASKAH;
        $konteks = json_encode([
            'nama_ujian' => $ujian->nama,
            'mata_pelajaran' => $ujian->mataPelajaran->nama ?? '-',
            'tingkat' => $ujian->tingkat,
            'struktur_awal' => $ujian->struktur_soal ?? [],
        ], JSON_UNESCAPED_UNICODE);

        $teks = $this->klien->hasilkanMultimodal(
            $instruksi,
            "Konteks ujian: {$konteks}",
            $lampiran,
            [
                'maxOutputTokens' => 8192,
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'butir' => [
                            'type' => 'ARRAY',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'nomor' => ['type' => 'INTEGER'],
                                    'jenis' => ['type' => 'STRING'],
                                    'kunci' => ['type' => 'STRING'],
                                    'jumlah_opsi' => ['type' => 'INTEGER'],
                                    'catatan' => ['type' => 'STRING'],
                                ],
                                'required' => ['nomor', 'jenis', 'kunci'],
                            ],
                        ],
                    ],
                    'required' => ['butir'],
                ],
            ],
            max(60, (int) config('services.gemini.timeout', 30)),
        );

        $decoded = json_decode($teks, true);
        $butirList = is_array($decoded['butir'] ?? null) ? $decoded['butir'] : [];

        if ($butirList === []) {
            throw new RuntimeException('Gemini tidak menemukan butir soal atau kunci jawaban pada dokumen.');
        }

        $struktur = [];
        $kunci = [];
        $catatan = [];

        foreach ($butirList as $item) {
            if (! is_array($item) || ! isset($item['nomor'])) {
                continue;
            }

            $nomor = (int) $item['nomor'];
            $jenis = JenisSoal::tryFrom((string) ($item['jenis'] ?? 'pg')) ?? JenisSoal::PilihanGanda;
            $nilaiKunci = trim((string) ($item['kunci'] ?? ''));

            if ($jenis !== JenisSoal::Esai) {
                $nilaiKunci = PenilaianUjian::rapikan($nilaiKunci);
            }

            $struktur[] = [
                'nomor' => $nomor,
                'jenis' => $jenis->value,
                'bobot' => $jenis === JenisSoal::Esai ? 5 : 1,
                'jumlah_opsi' => max(0, (int) ($item['jumlah_opsi'] ?? ($jenis === JenisSoal::Esai ? 0 : 4))),
            ];

            $kunci[(string) $nomor] = $nilaiKunci;

            if (filled($item['catatan'] ?? null)) {
                $catatan[(string) $nomor] = trim((string) $item['catatan']);
            }
        }

        return [
            'struktur_soal' => $struktur,
            'kunci_jawaban' => $kunci,
            'catatan' => $catatan,
        ];
    }

    /**
     * Reads an uncalibrated paper LJK photo using Gemini Vision as a fallback.
     *
     * @return array{nomor_peserta: string|null, nama_siswa: string|null, jawaban: array<int|string, string>, ragu_nomor: list<int>}
     */
    public function bacaLjkDenganAi(Ujian $ujian, string $mimeType, string $base64Image): array
    {
        $konteks = json_encode([
            'nama_ujian' => $ujian->nama,
            'struktur_soal' => $ujian->struktur_soal ?? [],
        ], JSON_UNESCAPED_UNICODE);

        $teks = $this->klien->hasilkanMultimodal(
            static::INSTRUKSI_LJK,
            "Konteks struktur LJK: {$konteks}",
            [['mime_type' => $mimeType, 'data' => $base64Image]],
            [
                'maxOutputTokens' => 4096,
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'nomor_peserta' => ['type' => 'STRING'],
                        'nama_siswa' => ['type' => 'STRING'],
                        'jawaban' => [
                            'type' => 'ARRAY',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'nomor' => ['type' => 'INTEGER'],
                                    'nilai' => ['type' => 'STRING'],
                                    'ragu' => ['type' => 'BOOLEAN'],
                                ],
                                'required' => ['nomor', 'nilai'],
                            ],
                        ],
                    ],
                    'required' => ['jawaban'],
                ],
            ],
            max(45, (int) config('services.gemini.timeout', 30)),
        );

        $decoded = json_decode($teks, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Gagal membaca LJK dengan AI.');
        }

        $jawaban = [];
        $ragu = [];

        foreach ((array) ($decoded['jawaban'] ?? []) as $row) {
            if (! is_array($row) || ! isset($row['nomor'])) {
                continue;
            }

            $no = (int) $row['nomor'];
            $val = PenilaianUjian::rapikan($row['nilai'] ?? '');
            $jawaban[(string) $no] = $val;

            if (! empty($row['ragu'])) {
                $ragu[] = $no;
            }
        }

        return [
            'nomor_peserta' => filled($decoded['nomor_peserta'] ?? null) ? trim((string) $decoded['nomor_peserta']) : null,
            'nama_siswa' => filled($decoded['nama_siswa'] ?? null) ? trim((string) $decoded['nama_siswa']) : null,
            'jawaban' => $jawaban,
            'ragu_nomor' => $ragu,
        ];
    }
}
