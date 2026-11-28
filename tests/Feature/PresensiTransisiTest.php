<?php

use App\Enums\JenisAgenda;
use App\Enums\Semester;
use App\Models\KalenderAkademik;
use App\Models\Kelas;
use App\Models\PengaturanPresensi;
use App\Models\PresensiIbadahSiswa;
use App\Models\PresensiSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Harian\PresensiIbadahService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pengaturan mode presensi kelas dan ibadah dapat diatur terpisah', function () {
    $pengaturan = PengaturanPresensi::aktif();
    $pengaturan->update([
        'mode_presensi_kelas' => 'digital',
        'mode_presensi_ibadah' => 'konvensional',
    ]);

    $fresh = PengaturanPresensi::aktif();
    expect($fresh->mode_presensi_kelas)->toBe('digital');
    expect($fresh->mode_presensi_ibadah)->toBe('konvensional');
});

test('sesi sholat dzuhur nonaktif pada hari jumat, hari libur, dan saat ditiadakan mendadak', function () {
    $user = User::factory()->create();
    TahunAjaran::query()->create(['nama' => '2026/2027', 'is_aktif' => true]);
    $service = app(PresensiIbadahService::class);

    // 2026-11-27 adalah hari Jumat -> Dzuhur otomatis nonaktif
    $jumat = $service->sesiAktif('2026-11-27', 'sholat_berjamaah');
    expect($jumat['aktif'])->toBeFalse();

    // 2026-11-26 adalah hari Kamis -> aktif
    $kamis = $service->sesiAktif('2026-11-26', 'sholat_berjamaah');
    expect($kamis['aktif'])->toBeTrue();

    // Ditiadakan mendadak (pulang awal) -> nonaktif
    $service->tiadakan($user, '2026-11-26', 'sholat_berjamaah', 'Pulang jam 10 ada rapat');
    $kamisDitiadakan = $service->sesiAktif('2026-11-26', 'sholat_berjamaah');
    expect($kamisDitiadakan['aktif'])->toBeFalse();

    // Hari libur Kalender Akademik -> nonaktif
    $tahun = TahunAjaran::query()->where('is_aktif', true)->firstOrFail();
    KalenderAkademik::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'nama' => 'Libur Nasional',
        'jenis' => JenisAgenda::Libur,
        'tanggal_mulai' => '2026-11-30',
        'tanggal_selesai' => '2026-11-30',
    ]);
    $seninLibur = $service->sesiAktif('2026-11-30', 'sholat_berjamaah');
    expect($seninLibur['aktif'])->toBeFalse();
});

test('auto-alfa tidak mengalfakan siswa yang sudah tap masuk tanpa tap pulang dan melewati ibadah tanpa aktivitas', function () {
    $user = User::factory()->create();
    $tahun = TahunAjaran::query()->create(['nama' => '2026/2027', 'is_aktif' => true]);
    $kelas = Kelas::factory()->create(['tingkat' => 7, 'nama' => 'VII A', 'is_aktif' => true]);

    $siswaHadirTanpaPulang = Siswa::factory()->create(['kelas_id' => $kelas->id, 'status' => 'aktif']);
    $siswaLupaAbsen = Siswa::factory()->create(['kelas_id' => $kelas->id, 'status' => 'aktif']);

    // Tanggal 2026-11-26 (Kamis)
    $tanggal = '2026-11-26';
    PresensiSiswa::query()->create([
        'siswa_id' => $siswaHadirTanpaPulang->id,
        'kelas_id' => $kelas->id,
        'tahun_ajaran_id' => $tahun->id,
        'semester' => Semester::Ganjil->value,
        'tanggal' => $tanggal,
        'status' => 'hadir',
        'jam_masuk' => '06:55',
        'jam_pulang' => null,
        'terlambat_menit' => 0,
        'pencatat_id' => $user->id,
    ]);

    $hasil = app(PresensiIbadahService::class)->prosesAutoAlfa($tanggal, $user->id, true);

    // Siswa yang sudah tap masuk tetap hadir meski belum tap pulang
    $this->assertDatabaseHas('presensi_siswas', [
        'siswa_id' => $siswaHadirTanpaPulang->id,
        'tanggal' => $tanggal,
        'status' => 'hadir',
    ]);

    // Siswa yang belum absen sama sekali ditandai alpa karena ada aktivitas presensi kelas hari itu
    expect($hasil['kelas_alpa'])->toBe(1);
    $this->assertDatabaseHas('presensi_siswas', [
        'siswa_id' => $siswaLupaAbsen->id,
        'tanggal' => $tanggal,
        'status' => 'alpa',
    ]);

    // Karena 0 aktivitas ibadah pada hari itu, ibadah_alpa harus 0
    expect($hasil['ibadah_alpa'])->toBe(0);
    expect(PresensiIbadahSiswa::query()->count())->toBe(0);
});
