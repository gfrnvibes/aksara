<?php

namespace App\Services\Kurikulum;

use App\Enums\JenisPenilaian;
use App\Enums\Semester;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\PenilaianMapel;
use App\Models\Rapor;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Support\Collection;

class KalkulatorNilaiMerdeka
{
    /**
     * Hitung rata-rata sumatif, nilai SAS, dan Nilai Akhir (NA) untuk setiap siswa di kelas/mapel.
     *
     * @param  Collection<int, Siswa>|array<int, int>  $siswaIds
     * @return array<int, array{rata_sumatif: float|null, nilai_sas: int|null, nilai_akhir: int|null}>
     */
    public function hitungUntukKelas(
        int $tahunAjaranId,
        Semester $semester,
        int $kelasId,
        int $mataPelajaranId,
        Collection|array $siswaIds,
    ): array {
        $ids = $siswaIds instanceof Collection ? $siswaIds->pluck('id')->all() : $siswaIds;
        if ($ids === []) {
            return [];
        }

        $tahunAjaran = TahunAjaran::query()->find($tahunAjaranId);
        $bobotSumatif = $tahunAjaran->bobot_sumatif ?? 50;
        $bobotSas = $tahunAjaran->bobot_sas ?? 50;

        $penilaian = PenilaianMapel::query()
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->where('kelas_id', $kelasId)
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->with(['detailNilai' => fn ($q) => $q->whereIn('siswa_id', $ids)->whereNotNull('nilai')])
            ->get();

        $sumatifPerSiswa = [];
        $sasPerSiswa = [];

        foreach ($penilaian as $item) {
            foreach ($item->detailNilai as $detail) {
                if ($detail->nilai === null) {
                    continue;
                }
                if ($item->jenis === JenisPenilaian::Sumatif) {
                    $sumatifPerSiswa[$detail->siswa_id][] = $detail->nilai;
                } elseif ($item->nomor === 1) {
                    $sasPerSiswa[$detail->siswa_id] = $detail->nilai;
                }
            }
        }

        $hasil = [];
        foreach ($ids as $siswaId) {
            $listSumatif = $sumatifPerSiswa[$siswaId] ?? [];
            $rataSumatif = $listSumatif !== [] ? round(array_sum($listSumatif) / count($listSumatif), 2) : null;
            $nilaiSas = $sasPerSiswa[$siswaId] ?? null;

            $nilaiAkhir = $this->hitungNilaiAkhir($rataSumatif, $nilaiSas, $bobotSumatif, $bobotSas);

            $hasil[(int) $siswaId] = [
                'rata_sumatif' => $rataSumatif,
                'nilai_sas' => $nilaiSas,
                'nilai_akhir' => $nilaiAkhir,
            ];
        }

        return $hasil;
    }

    public function hitungNilaiAkhir(
        ?float $rataSumatif,
        ?int $nilaiSas,
        int $bobotSumatif = 50,
        int $bobotSas = 50,
    ): ?int {
        if ($rataSumatif === null && $nilaiSas === null) {
            return null;
        }

        if ($rataSumatif !== null && $nilaiSas === null) {
            return (int) round($rataSumatif);
        }

        if ($rataSumatif === null) {
            return $nilaiSas;
        }

        $totalBobot = max(1, $bobotSumatif + $bobotSas);

        return (int) round((($rataSumatif * $bobotSumatif) + ($nilaiSas * $bobotSas)) / $totalBobot);
    }

    /**
     * Sinkronkan hasil perhitungan Sumatif + SAS ke nilai_rapors.nilai_akhir.
     *
     * @param  array<int, int>  $siswaIds
     */
    public function sinkronkanNilaiAkhir(
        int $tahunAjaranId,
        Semester $semester,
        int $kelasId,
        int $mataPelajaranId,
        array $siswaIds,
        ?int $kkm = null,
    ): int {
        if ($siswaIds === []) {
            return 0;
        }

        $kalkulasi = $this->hitungUntukKelas($tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $siswaIds);
        $kkmDefault = $kkm ?? (int) (MataPelajaran::query()->whereKey($mataPelajaranId)->value('kkm') ?? 75);

        $raporPerSiswa = Rapor::query()
            ->withTrashed()
            ->whereIn('siswa_id', $siswaIds)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('siswa_id');

        $diperbarui = 0;

        foreach ($siswaIds as $siswaId) {
            $nilaiAkhir = $kalkulasi[$siswaId]['nilai_akhir'] ?? null;
            /** @var Rapor|null $rapor */
            $rapor = $raporPerSiswa->get($siswaId);

            if ($rapor?->trashed()) {
                continue;
            }

            if ($nilaiAkhir === null) {
                continue;
            }

            $rapor ??= Rapor::query()->create([
                'siswa_id' => $siswaId,
                'tahun_ajaran_id' => $tahunAjaranId,
                'semester' => $semester,
                'kelas_id' => $kelasId,
            ]);

            $existing = NilaiRapor::query()
                ->where('rapor_id', $rapor->id)
                ->where('mata_pelajaran_id', $mataPelajaranId)
                ->first();

            NilaiRapor::query()->updateOrCreate(
                ['rapor_id' => $rapor->id, 'mata_pelajaran_id' => $mataPelajaranId],
                [
                    'kkm' => $existing->kkm ?? $kkmDefault,
                    'nilai_akhir' => $nilaiAkhir,
                ],
            );

            $diperbarui++;
        }

        return $diperbarui;
    }

    /**
     * Kumpulkan materi dari semua Sumatif dan SAS yang terisi sebagai konteks AI Capaian Kompetensi.
     */
    public function ringkasanMateri(
        int $tahunAjaranId,
        Semester $semester,
        int $kelasId,
        int $mataPelajaranId,
    ): ?string {
        $materis = PenilaianMapel::query()
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->where('kelas_id', $kelasId)
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->whereNotNull('materi')
            ->orderByRaw("CASE WHEN jenis = 'sumatif' THEN 0 ELSE 1 END")
            ->orderBy('nomor')
            ->get()
            ->map(function (PenilaianMapel $p): ?string {
                $teks = trim((string) $p->materi);
                if ($teks === '') {
                    return null;
                }

                return "{$p->labelKode()}: {$teks}";
            })
            ->filter()
            ->values()
            ->all();

        return $materis === [] ? null : implode('; ', $materis);
    }
}
