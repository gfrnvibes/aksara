<?php

namespace App\Services\Nilai;

use App\Enums\JenisPenilaian;
use App\Enums\Semester;
use App\Models\DetailNilaiSiswa;
use App\Models\PenilaianMapel;
use App\Models\Siswa;
use App\Services\Kurikulum\KalkulatorNilaiMerdeka;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

class ImporNilaiTemplateRdm
{
    public function __construct(
        private readonly KalkulatorNilaiMerdeka $kalkulator,
    ) {}

    /**
     * Impor file Excel format Template Sumatif (SUM 1..15) atau Template SAS (SAS 1).
     *
     * @return array{
     *     jenis: string,
     *     sheet_diproses: int,
     *     nilai_tersimpan: int,
     *     nilai_akhir_diperbarui: int,
     *     rdm_id_disinkronkan: int,
     *     siswa_tidak_ditemukan: list<string>,
     * }
     */
    public function impor(
        string $filePath,
        int $tahunAjaranId,
        Semester $semester,
        int $kelasId,
        int $mataPelajaranId,
    ): array {
        $daftarSiswa = Siswa::query()
            ->anggotaKelas($kelasId, $tahunAjaranId)
            ->get();

        $byNisn = [];
        $byNis = [];
        $byRdmId = [];
        $byNama = [];

        foreach ($daftarSiswa as $s) {
            if (filled($s->nisn)) {
                $byNisn[trim((string) $s->nisn)] = $s;
            }
            if (filled($s->nis)) {
                $byNis[trim((string) $s->nis)] = $s;
            }
            if (filled($s->rdm_id)) {
                $byRdmId[trim((string) $s->rdm_id)] = $s;
            }
            $byNama[mb_strtolower(trim($s->nama_lengkap))] = $s;
        }

        $reader = new Reader;
        $reader->open($filePath);

        $sheetDiproses = 0;
        $nilaiTersimpan = 0;
        $rdmIdDisinkronkan = 0;
        $tidakDitemukan = [];
        $jenisTerdeteksi = null;

        try {
            DB::transaction(function () use (
                $reader,
                $tahunAjaranId,
                $semester,
                $kelasId,
                $mataPelajaranId,
                $byNisn,
                $byNis,
                $byRdmId,
                $byNama,
                &$sheetDiproses,
                &$nilaiTersimpan,
                &$rdmIdDisinkronkan,
                &$tidakDitemukan,
                &$jenisTerdeteksi,
            ): void {
                foreach ($reader->getSheetIterator() as $sheet) {
                    $sheetName = strtoupper(trim($sheet->getName()));

                    $jenis = null;
                    $nomor = 1;

                    if (preg_match('/^SUM\s*(\d+)$/', $sheetName, $m)) {
                        $nomor = (int) $m[1];
                        if ($nomor >= 1 && $nomor <= PenilaianMapel::MAX_SUMATIF) {
                            $jenis = JenisPenilaian::Sumatif;
                        }
                    } elseif (preg_match('/^SAS(?:\s*(\d+))?$/', $sheetName, $m)) {
                        $nomor = (int) ($m[1] ?? 1);
                        if ($nomor === 1) {
                            $jenis = JenisPenilaian::Sas;
                        }
                    }

                    if ($jenis === null) {
                        continue;
                    }

                    $jenisTerdeteksi ??= $jenis->value;
                    $materi = null;
                    $kktp = null;
                    $headerMap = null;
                    $barisSiswa = [];

                    foreach ($sheet->getRowIterator() as $row) {
                        $cells = $row->toArray();
                        $col0 = $this->cellToString($cells[0] ?? null);
                        $col0Lower = mb_strtolower($col0);

                        if ($headerMap === null) {
                            if ($col0Lower === 'materi') {
                                $materi = $this->firstNonEmpty($cells, 1, 5);

                                continue;
                            }

                            if ($col0Lower === 'kktp') {
                                $kktpRaw = $this->firstNonEmpty($cells, 1, 5);
                                if ($kktpRaw !== null && is_numeric($kktpRaw)) {
                                    $kktp = max(0, min(100, (int) round((float) $kktpRaw)));
                                }

                                continue;
                            }

                            $detected = $this->detectHeader($cells);
                            if ($detected !== null) {
                                $headerMap = $detected;
                            }

                            continue;
                        }

                        $barisSiswa[] = $cells;
                    }

                    if ($headerMap === null) {
                        continue;
                    }

                    $adaIsi = filled($materi);
                    $nilaiBaris = [];

                    foreach ($barisSiswa as $cells) {
                        $nis = $this->cellToString($cells[$headerMap['nis']] ?? null);
                        $nisn = $this->cellToString($cells[$headerMap['nisn']] ?? null);
                        $rdmId = $headerMap['id_siswa'] !== null
                            ? $this->cellToString($cells[$headerMap['id_siswa']] ?? null)
                            : '';
                        $nama = $this->cellToString($cells[$headerMap['nama']] ?? null);
                        $rawNilai = $cells[$headerMap['nilai']] ?? null;

                        if ($nis === '' && $nisn === '' && $nama === '') {
                            continue;
                        }

                        $nilai = null;
                        $rawNilaiStr = $this->cellToString($rawNilai);
                        if ($rawNilaiStr !== '' && is_numeric($rawNilaiStr)) {
                            $nilai = max(0, min(100, (int) round((float) $rawNilaiStr)));
                            $adaIsi = true;
                        }

                        $siswa = ($nisn !== '' ? ($byNisn[$nisn] ?? null) : null)
                            ?? ($nis !== '' ? ($byNis[$nis] ?? null) : null)
                            ?? ($rdmId !== '' ? ($byRdmId[$rdmId] ?? null) : null)
                            ?? ($nama !== '' ? ($byNama[mb_strtolower($nama)] ?? null) : null);

                        if (! $siswa instanceof Siswa) {
                            if ($nilai !== null) {
                                $tidakDitemukan[] = "{$sheetName}: {$nama} ({$nis})";
                            }

                            continue;
                        }

                        $atributSinkron = [];
                        if ($rdmId !== '' && $siswa->rdm_id !== $rdmId) {
                            $atributSinkron['rdm_id'] = $rdmId;
                            $rdmIdDisinkronkan++;
                        }
                        if (
                            $nis !== ''
                            && (blank($siswa->nis) || str_starts_with((string) $siswa->nis, 'EMIS-'))
                            && ! Siswa::query()->where('nis', $nis)->whereKeyNot($siswa->id)->exists()
                        ) {
                            $atributSinkron['nis'] = $nis;
                        }
                        if ($atributSinkron !== []) {
                            $siswa->update($atributSinkron);
                        }

                        $nilaiBaris[$siswa->id] = $nilai;
                    }

                    if (! $adaIsi && array_filter($nilaiBaris, fn (?int $n): bool => $n !== null) === []) {
                        continue;
                    }

                    $penilaian = PenilaianMapel::query()->updateOrCreate(
                        [
                            'tahun_ajaran_id' => $tahunAjaranId,
                            'semester' => $semester,
                            'kelas_id' => $kelasId,
                            'mata_pelajaran_id' => $mataPelajaranId,
                            'jenis' => $jenis,
                            'nomor' => $nomor,
                        ],
                        [
                            'materi' => $materi,
                            'kktp' => $jenis === JenisPenilaian::Sumatif ? $kktp : null,
                        ],
                    );

                    foreach ($nilaiBaris as $siswaId => $nilai) {
                        if ($nilai === null) {
                            continue;
                        }

                        DetailNilaiSiswa::query()->updateOrCreate(
                            ['penilaian_mapel_id' => $penilaian->id, 'siswa_id' => $siswaId],
                            ['nilai' => $nilai],
                        );
                        $nilaiTersimpan++;
                    }

                    $sheetDiproses++;
                }
            });
        } finally {
            $reader->close();
        }

        $diperbarui = $this->kalkulator->sinkronkanNilaiAkhir(
            $tahunAjaranId,
            $semester,
            $kelasId,
            $mataPelajaranId,
            $daftarSiswa->pluck('id')->all(),
        );

        return [
            'jenis' => $jenisTerdeteksi ?? 'tidak_dikenali',
            'sheet_diproses' => $sheetDiproses,
            'nilai_tersimpan' => $nilaiTersimpan,
            'nilai_akhir_diperbarui' => $diperbarui,
            'rdm_id_disinkronkan' => $rdmIdDisinkronkan,
            'siswa_tidak_ditemukan' => array_values(array_unique($tidakDitemukan)),
        ];
    }

    private function cellToString(mixed $val): string
    {
        if (is_string($val) || is_int($val) || is_float($val)) {
            return trim((string) $val);
        }

        return '';
    }

    /**
     * @param  array<int, mixed>  $cells
     */
    private function firstNonEmpty(array $cells, int $start, int $end): ?string
    {
        for ($i = $start; $i <= $end; $i++) {
            $val = $this->cellToString($cells[$i] ?? null);
            if ($val !== '') {
                return $val;
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array{id_siswa: int|null, nis: int, nisn: int, nama: int, nilai: int}|null
     */
    private function detectHeader(array $cells): ?array
    {
        $map = [
            'id_siswa' => null,
            'nis' => null,
            'nisn' => null,
            'nama' => null,
            'nilai' => null,
        ];

        foreach ($cells as $idx => $cell) {
            $label = mb_strtolower($this->cellToString($cell));
            if ($label === 'id siswa') {
                $map['id_siswa'] = $idx;
            } elseif ($label === 'nis') {
                $map['nis'] = $idx;
            } elseif ($label === 'nisn') {
                $map['nisn'] = $idx;
            } elseif ($label === 'nama') {
                $map['nama'] = $idx;
            } elseif ($label === 'nilai') {
                $map['nilai'] = $idx;
            }
        }

        if ($map['nis'] === null || $map['nama'] === null || $map['nilai'] === null) {
            return null;
        }

        return [
            'id_siswa' => $map['id_siswa'],
            'nis' => $map['nis'],
            'nisn' => $map['nisn'] ?? $map['nis'],
            'nama' => $map['nama'],
            'nilai' => $map['nilai'],
        ];
    }
}
