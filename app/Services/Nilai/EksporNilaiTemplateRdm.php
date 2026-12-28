<?php

namespace App\Services\Nilai;

use App\Enums\JenisPenilaian;
use App\Enums\Semester;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PenilaianMapel;
use App\Models\Siswa;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class EksporNilaiTemplateRdm
{
    /**
     * Buat file Excel template Sumatif (SUM 1..15) atau SAS (SAS 1) siap unduh.
     *
     * @return array{path: string, filename: string}
     */
    public function ekspor(
        int $tahunAjaranId,
        Semester $semester,
        int $kelasId,
        int $mataPelajaranId,
        JenisPenilaian $jenis,
    ): array {
        $kelas = Kelas::query()->findOrFail($kelasId);
        $mapel = MataPelajaran::query()->findOrFail($mataPelajaranId);

        $daftarSiswa = Siswa::query()
            ->anggotaKelas($kelasId, $tahunAjaranId)
            ->orderBy('nama_lengkap')
            ->get();

        $penilaianPerNomor = PenilaianMapel::query()
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->where('kelas_id', $kelasId)
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->where('jenis', $jenis)
            ->with('detailNilai')
            ->get()
            ->keyBy('nomor');

        $tempDir = storage_path('app/private/temp-exports');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $prefixNama = $jenis === JenisPenilaian::Sumatif ? 'Template_Nilai_Sumatif' : 'Template_SAS';
        $safeKelas = preg_replace('/[^A-Za-z0-9._-]+/', '-', $kelas->nama) ?: 'Kelas';
        $filename = "{$prefixNama}-{$safeKelas}.xlsx";
        $path = $tempDir.'/'.uniqid('nilai_', true).'.xlsx';

        $writer = new Writer;
        $writer->openToFile($path);

        $jumlahSheet = $jenis === JenisPenilaian::Sumatif ? PenilaianMapel::MAX_SUMATIF : 1;

        for ($nomor = 1; $nomor <= $jumlahSheet; $nomor++) {
            $sheetName = "{$jenis->prefixSheet()} {$nomor}";
            if ($nomor === 1) {
                $writer->getCurrentSheet()->setName($sheetName);
            } else {
                $writer->addNewSheetAndMakeItCurrent()->setName($sheetName);
            }

            /** @var PenilaianMapel|null $penilaian */
            $penilaian = $penilaianPerNomor->get($nomor);
            $nilaiMap = $penilaian?->detailNilai->pluck('nilai', 'siswa_id')->all() ?? [];

            $writer->addRow(Row::fromValues([
                $jenis === JenisPenilaian::Sumatif ? 'Template Nilai Sumatif' : 'Template SAS',
            ]));
            $writer->addRow(Row::fromValues([
                'Nama',
                '',
                '',
                'Kelas/Mapel:',
                "{$kelas->nama}/{$mapel->nama}",
            ]));
            $writer->addRow(Row::fromValues([
                'Materi',
                $penilaian->materi ?? '',
            ]));
            $writer->addRow(Row::fromValues(['']));

            if ($jenis === JenisPenilaian::Sumatif) {
                $writer->addRow(Row::fromValues([
                    'KKTP',
                    $penilaian->kktp ?? $mapel->kkm ?? 75,
                ]));
            } else {
                $writer->addRow(Row::fromValues(['']));
            }

            $writer->addRow(Row::fromValues([
                'No',
                'ID Siswa',
                'NIS',
                'Nisn',
                'Nama',
                'Nilai',
            ]));

            foreach ($daftarSiswa as $index => $siswa) {
                $writer->addRow(Row::fromValues([
                    $index + 1,
                    $siswa->rdm_id ?? '',
                    $siswa->nis,
                    $siswa->nisn ?? '',
                    $siswa->nama_lengkap,
                    $nilaiMap[$siswa->id] ?? '',
                ]));
            }
        }

        $writer->close();

        return [
            'path' => $path,
            'filename' => $filename,
        ];
    }
}
