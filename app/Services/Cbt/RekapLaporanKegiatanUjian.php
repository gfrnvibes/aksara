<?php

namespace App\Services\Cbt;

use App\Models\KegiatanUjian;
use App\Models\PengawasSesiUjian;
use App\Models\PesertaUjian;
use App\Models\Ujian;
use Illuminate\Support\Collection;

class RekapLaporanKegiatanUjian
{
    /**
     * @return array{
     *     total_peserta_terpetakan: int,
     *     total_ruang: int,
     *     total_panitia: int,
     *     total_sesi: int,
     *     total_plot_pengawas: int,
     *     total_berita_acara_disahkan: int,
     *     total_hadir_sesi: int,
     *     total_tidak_hadir_sesi: int,
     *     persen_kehadiran: float|null,
     *     rekap_ujian: list<array{
     *         id: int,
     *         nama: string,
     *         mapel: string,
     *         tingkat: int,
     *         kkm: int,
     *         jumlah_peserta: int,
     *         jumlah_dinilai: int,
     *         jumlah_tuntas: int,
     *         rata_rata: float|null,
     *         persen_tuntas: float|null,
     *     }>,
     *     rekap_kelas: list<array{
     *         kelas: string,
     *         jumlah_dinilai: int,
     *         jumlah_tuntas: int,
     *         rata_rata: float|null,
     *         persen_tuntas: float|null,
     *     }>,
     *     rata_rata_keseluruhan: float|null,
     *     persen_tuntas_keseluruhan: float|null,
     * }
     */
    public function susun(KegiatanUjian $kegiatan): array
    {
        $totalRuang = $kegiatan->ruang()->count();
        $totalPeserta = $kegiatan->penempatan()->count();
        $totalPanitia = $kegiatan->panitia()->count();

        $sesiIds = $kegiatan->jadwalUjian()
            ->where('is_istirahat', false)
            ->pluck('id');

        $plotQuery = PengawasSesiUjian::query()->whereIn('jadwal_ujian_id', $sesiIds);
        $totalPlot = (clone $plotQuery)->whereNotNull('gtk_id')->count();
        $beritaAcara = (clone $plotQuery)->whereNotNull('berita_acara_disahkan_at')->get();

        $totalHadir = (int) $beritaAcara->sum(fn (PengawasSesiUjian $p): int => (int) ($p->jumlah_hadir ?? 0));
        $totalTidakHadir = (int) $beritaAcara->sum(fn (PengawasSesiUjian $p): int => (int) ($p->jumlah_tidak_hadir ?? 0));
        $totalKehadiranTercatat = $totalHadir + $totalTidakHadir;
        $persenKehadiran = $totalKehadiranTercatat > 0
            ? round(($totalHadir / $totalKehadiranTercatat) * 100, 1)
            : null;

        /** @var Collection<int, Ujian> $ujians */
        $ujians = $kegiatan->ujian()
            ->with(['mataPelajaran', 'peserta.kelas'])
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get();

        $rekapUjian = [];
        $semuaNilai = [];
        $semuaTuntas = 0;
        $semuaDinilai = 0;
        $perKelas = [];

        foreach ($ujians as $ujian) {
            $pesertaList = $ujian->peserta;
            $dinilai = $pesertaList->filter(fn (PesertaUjian $p): bool => $p->nilai !== null);
            $jumlahDinilai = $dinilai->count();
            $jumlahTuntas = $dinilai->filter(fn (PesertaUjian $p): bool => (float) $p->nilai >= $ujian->kkm)->count();
            $rata = $jumlahDinilai > 0
                ? round((float) $dinilai->avg(fn (PesertaUjian $p): float => (float) $p->nilai), 1)
                : null;

            $rekapUjian[] = [
                'id' => $ujian->id,
                'nama' => $ujian->nama,
                'mapel' => $ujian->mataPelajaran->nama ?? '-',
                'tingkat' => $ujian->tingkat,
                'kkm' => $ujian->kkm,
                'jumlah_peserta' => $pesertaList->count(),
                'jumlah_dinilai' => $jumlahDinilai,
                'jumlah_tuntas' => $jumlahTuntas,
                'rata_rata' => $rata,
                'persen_tuntas' => $jumlahDinilai > 0 ? round(($jumlahTuntas / $jumlahDinilai) * 100, 1) : null,
            ];

            foreach ($dinilai as $p) {
                $nilai = (float) $p->nilai;
                $tuntas = $nilai >= $ujian->kkm;
                $semuaNilai[] = $nilai;
                $semuaDinilai++;
                if ($tuntas) {
                    $semuaTuntas++;
                }

                $namaKelas = $p->kelas->nama ?? 'Tanpa Kelas';
                $perKelas[$namaKelas] ??= ['nilai' => [], 'tuntas' => 0, 'dinilai' => 0];
                $perKelas[$namaKelas]['nilai'][] = $nilai;
                $perKelas[$namaKelas]['dinilai']++;
                if ($tuntas) {
                    $perKelas[$namaKelas]['tuntas']++;
                }
            }
        }

        ksort($perKelas);
        $rekapKelas = [];
        foreach ($perKelas as $namaKelas => $data) {
            $rekapKelas[] = [
                'kelas' => $namaKelas,
                'jumlah_dinilai' => $data['dinilai'],
                'jumlah_tuntas' => $data['tuntas'],
                'rata_rata' => round(array_sum($data['nilai']) / $data['dinilai'], 1),
                'persen_tuntas' => round(($data['tuntas'] / $data['dinilai']) * 100, 1),
            ];
        }

        return [
            'total_peserta_terpetakan' => $totalPeserta,
            'total_ruang' => $totalRuang,
            'total_panitia' => $totalPanitia,
            'total_sesi' => $sesiIds->count(),
            'total_plot_pengawas' => $totalPlot,
            'total_berita_acara_disahkan' => $beritaAcara->count(),
            'total_hadir_sesi' => $totalHadir,
            'total_tidak_hadir_sesi' => $totalTidakHadir,
            'persen_kehadiran' => $persenKehadiran,
            'rekap_ujian' => $rekapUjian,
            'rekap_kelas' => $rekapKelas,
            'rata_rata_keseluruhan' => $semuaDinilai > 0 ? round(array_sum($semuaNilai) / $semuaDinilai, 1) : null,
            'persen_tuntas_keseluruhan' => $semuaDinilai > 0 ? round(($semuaTuntas / $semuaDinilai) * 100, 1) : null,
        ];
    }
}
