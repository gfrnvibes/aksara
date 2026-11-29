<?php

namespace App\Services\Harian;

use App\Enums\Hari;
use App\Models\JadwalIbadah;
use App\Models\KegiatanIbadahSiswa;
use App\Models\PengecualianIbadah;
use App\Models\PengaturanPresensi;
use App\Models\PresensiIbadahSiswa;
use App\Models\PresensiSiswa;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PresensiIbadahService
{
    /**
     * @return array{aktif: bool, alasan: ?string}
     */
    public function sesiAktif(string $tanggal, string $jenis): array
    {
        $date = Carbon::parse($tanggal, 'Asia/Jakarta');
        $hari = Hari::dariTanggal($date);

        if ($hari === null) {
            return ['aktif' => false, 'alasan' => 'Hari Minggu (akhir pekan).'];
        }

        if ($ketLibur = AksesHarian::keteranganLibur($tanggal)) {
            return ['aktif' => false, 'alasan' => $ketLibur];
        }

        $jadwal = JadwalIbadah::query()->where('jenis', $jenis)->first();
        if ($jadwal !== null) {
            if (! $jadwal->aktif) {
                return ['aktif' => false, 'alasan' => "{$jadwal->nama} belum diaktifkan."];
            }

            $hariAktif = array_map('intval', $jadwal->hari_aktif ?? []);
            if (! in_array($hari->value, $hariAktif, true)) {
                return ['aktif' => false, 'alasan' => "{$jadwal->nama} tidak dijadwalkan pada hari {$hari->getLabel()}."];
            }
        }

        $pengecualian = PengecualianIbadah::query()
            ->whereDate('tanggal', $tanggal)
            ->where('jenis', $jenis)
            ->where('ditiadakan', true)
            ->first();

        if ($pengecualian !== null) {
            return [
                'aktif' => false,
                'alasan' => $pengecualian->keterangan ?: 'Sesi ibadah ditiadakan pada tanggal ini.',
            ];
        }

        return ['aktif' => true, 'alasan' => null];
    }

    public function tiadakan(User $user, string $tanggal, string $jenis, ?string $keterangan = null): PengecualianIbadah
    {
        return PengecualianIbadah::query()->updateOrCreate(
            [
                'tanggal' => $tanggal,
                'jenis' => $jenis,
            ],
            [
                'ditiadakan' => true,
                'keterangan' => filled($keterangan) ? trim($keterangan) : 'Pulang lebih awal / ditiadakan.',
                'pencatat_id' => $user->id,
            ],
        );
    }

    public function aktifkanKembali(string $tanggal, string $jenis): void
    {
        PengecualianIbadah::query()
            ->whereDate('tanggal', $tanggal)
            ->where('jenis', $jenis)
            ->delete();
    }

    /**
     * Automatically mark missing attendance as `alpa` at end of day while respecting holidays,
     * early-dismissal days (e.g. Friday), and 0-activity safety guards.
     *
     * @return array{kelas_alpa: int, ibadah_alpa: int, dilewati: ?string}
     */
    public function prosesAutoAlfa(string $tanggal, ?int $pencatatId = null, bool $paksa = false): array
    {
        $pengaturan = PengaturanPresensi::aktif();
        if (! $paksa && ! $pengaturan->auto_alfa_aktif) {
            return ['kelas_alpa' => 0, 'ibadah_alpa' => 0, 'dilewati' => 'Auto-alfa dinonaktifkan.'];
        }

        $date = Carbon::parse($tanggal, 'Asia/Jakarta');
        if (Hari::dariTanggal($date) === null) {
            return ['kelas_alpa' => 0, 'ibadah_alpa' => 0, 'dilewati' => 'Hari Minggu.'];
        }

        if ($ketLibur = AksesHarian::keteranganLibur($tanggal)) {
            return ['kelas_alpa' => 0, 'ibadah_alpa' => 0, 'dilewati' => $ketLibur];
        }

        $tahun = AksesHarian::tahun($tanggal);
        $semester = \App\Enums\Semester::berdasarkanTanggal($date)->value;
        $userId = $pencatatId ?? User::query()->orderBy('id')->value('id');
        if ($userId === null) {
            return ['kelas_alpa' => 0, 'ibadah_alpa' => 0, 'dilewati' => 'Tidak ada user pencatat.'];
        }

        $kelasAlpa = 0;
        $ibadahAlpa = 0;

        DB::transaction(function () use ($tanggal, $tahun, $semester, $userId, &$kelasAlpa, &$ibadahAlpa): void {
            // Only mark missing class attendance as alpa when at least 1 student has attendance on that date
            // (prevents mass-alpa on unrecorded school holidays).
            $adaAktivitasKelas = PresensiSiswa::query()->whereDate('tanggal', $tanggal)->exists();
            if ($adaAktivitasKelas) {
                $sudahAbsenIds = PresensiSiswa::query()
                    ->whereDate('tanggal', $tanggal)
                    ->pluck('siswa_id')
                    ->all();

                $siswaBelumAbsen = Siswa::query()
                    ->where('status', 'aktif')
                    ->whereNotNull('kelas_id')
                    ->whereNotIn('id', $sudahAbsenIds)
                    ->get(['id', 'kelas_id']);

                foreach ($siswaBelumAbsen as $siswa) {
                    PresensiSiswa::query()->create([
                        'siswa_id' => $siswa->id,
                        'kelas_id' => $siswa->kelas_id,
                        'tahun_ajaran_id' => $tahun->id,
                        'semester' => $semester,
                        'tanggal' => $tanggal,
                        'status' => 'alpa',
                        'terlambat_menit' => 0,
                        'catatan' => 'Otomatis: belum ada presensi hingga akhir hari.',
                        'pencatat_id' => $userId,
                    ]);
                    $kelasAlpa++;
                }
            }

            // For ibadah: only mark per-student alpa when the session is active AND has at least 1 individual record.
            // If 0 records exist (e.g. sudden early dismissal before Dzuhur), skip completely.
            $jadwalAktif = JadwalIbadah::query()->where('aktif', true)->get();
            $statusSakitIzin = PresensiSiswa::query()
                ->whereDate('tanggal', $tanggal)
                ->whereIn('status', ['sakit', 'izin'])
                ->pluck('status', 'siswa_id');

            foreach ($jadwalAktif as $jadwal) {
                $cek = $this->sesiAktif($tanggal, $jadwal->jenis);
                if (! $cek['aktif']) {
                    continue;
                }

                $kelasDenganTap = PresensiIbadahSiswa::query()
                    ->whereDate('tanggal', $tanggal)
                    ->where('jenis', $jadwal->jenis)
                    ->distinct()
                    ->pluck('kelas_id')
                    ->all();

                if ($kelasDenganTap === []) {
                    continue;
                }

                foreach ($kelasDenganTap as $kelasId) {
                    $sudahIbadahIds = PresensiIbadahSiswa::query()
                        ->whereDate('tanggal', $tanggal)
                        ->where('jenis', $jadwal->jenis)
                        ->where('kelas_id', $kelasId)
                        ->pluck('siswa_id')
                        ->all();

                    $belumIbadah = Siswa::query()
                        ->anggotaKelas((int) $kelasId, $tahun->id)
                        ->whereNotIn('id', $sudahIbadahIds)
                        ->get(['id']);

                    foreach ($belumIbadah as $siswa) {
                        $statusHarian = $statusSakitIzin->get($siswa->id);
                        PresensiIbadahSiswa::query()->create([
                            'tahun_ajaran_id' => $tahun->id,
                            'kelas_id' => (int) $kelasId,
                            'siswa_id' => $siswa->id,
                            'tanggal' => $tanggal,
                            'jenis' => $jadwal->jenis,
                            'status' => $statusHarian ?? 'alpa',
                            'metode' => 'otomatis',
                            'catatan' => $statusHarian !== null
                                ? 'Mengikuti status presensi kelas hari ini.'
                                : 'Otomatis: tidak ada catatan presensi ibadah.',
                            'pencatat_id' => $userId,
                        ]);
                        if ($statusHarian === null) {
                            $ibadahAlpa++;
                        }
                    }

                    $this->sinkronKeRekapKelas((int) $kelasId, $tahun->id, $tanggal, $jadwal->jenis, $userId);
                }
            }
        });

        return [
            'kelas_alpa' => $kelasAlpa,
            'ibadah_alpa' => $ibadahAlpa,
            'dilewati' => null,
        ];
    }

    public function sinkronKeRekapKelas(int $kelasId, int $tahunAjaranId, string $tanggal, string $jenis, int $pencatatId): void
    {
        $rows = PresensiIbadahSiswa::query()
            ->where('kelas_id', $kelasId)
            ->whereDate('tanggal', $tanggal)
            ->where('jenis', $jenis)
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $totalSiswa = Siswa::query()->anggotaKelas($kelasId, $tahunAjaranId)->count();
        $jumlahIkut = $rows->where('status', 'hadir')->count();
        $tidakIkut = $rows->where('status', '!=', 'hadir')
            ->groupBy('status')
            ->map(fn ($group, $status): string => $group->count().' '.(PresensiIbadahSiswa::STATUS[$status] ?? $status))
            ->values()
            ->implode(', ');

        KegiatanIbadahSiswa::query()->updateOrCreate(
            [
                'tahun_ajaran_id' => $tahunAjaranId,
                'kelas_id' => $kelasId,
                'tanggal' => $tanggal,
                'jenis' => $jenis,
            ],
            [
                'jumlah_siswa' => max($totalSiswa, $rows->count()),
                'jumlah_ikut' => $jumlahIkut,
                'alasan_ketidakikutsertaan' => $tidakIkut !== '' ? $tidakIkut : null,
                'pencatat_id' => $pencatatId,
            ],
        );
    }
}
