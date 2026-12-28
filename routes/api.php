<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\GuruDashboardController;
use App\Http\Controllers\Api\V1\GuruHarianController;
use App\Http\Controllers\Api\V1\GuruIbadahController;
use App\Http\Controllers\Api\V1\GuruJadwalController;
use App\Http\Controllers\Api\V1\GuruJurnalController;
use App\Http\Controllers\Api\V1\GuruKeuanganController;
use App\Http\Controllers\Api\V1\GuruNilaiController;
use App\Http\Controllers\Api\V1\GuruNotifikasiController;
use App\Http\Controllers\Api\V1\GuruPelanggaranController;
use App\Http\Controllers\Api\V1\GuruPerangkatController;
use App\Http\Controllers\Api\V1\GuruPresensiController;
use App\Http\Controllers\Api\V1\MonitoringPeranController;
use App\Http\Controllers\Api\V1\PengumumanController;
use App\Http\Controllers\Api\V1\PerpustakaanController;
use App\Http\Controllers\Api\V1\SiswaPortalController;
use App\Http\Controllers\Api\V1\UjianMobileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/login-siswa', [AuthController::class, 'loginSiswa'])->middleware('throttle:10,1');
    Route::get('/guru/kehadiran-gtk/{presensiGtk}/foto', [GuruHarianController::class, 'kehadiranGtkFoto'])
        ->name('api.guru.kehadiran-gtk.foto');
    Route::get('/perpustakaan/{buku}/viewer', [PerpustakaanController::class, 'viewer'])
        ->middleware('signed')
        ->name('api.perpustakaan.viewer');
    Route::get('/perpustakaan/{buku}/baca', [PerpustakaanController::class, 'baca'])
        ->middleware('signed')
        ->name('api.perpustakaan.baca');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/password', [AuthController::class, 'updatePassword']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::prefix('guru')->group(function (): void {
            Route::get('/beranda', [GuruDashboardController::class, 'index']);
            Route::get('/jadwal', [GuruJadwalController::class, 'index']);

            Route::get('/presensi/opsi', [GuruPresensiController::class, 'opsi']);
            Route::get('/presensi', [GuruPresensiController::class, 'index']);
            Route::post('/presensi', [GuruPresensiController::class, 'store']);

            Route::get('/presensi-ibadah', [GuruIbadahController::class, 'index']);
            Route::post('/presensi-ibadah', [GuruIbadahController::class, 'store']);
            Route::post('/presensi-ibadah/tiadakan', [GuruIbadahController::class, 'tiadakan']);
            Route::post('/presensi-ibadah/aktifkan', [GuruIbadahController::class, 'aktifkanKembali']);
            Route::get('/presensi-ibadah/siswa', [GuruIbadahController::class, 'siswaIndex']);
            Route::post('/presensi-ibadah/siswa', [GuruIbadahController::class, 'siswaStore']);
            Route::delete('/presensi-ibadah/{id}', [GuruIbadahController::class, 'destroy']);

            Route::get('/jurnal', [GuruJurnalController::class, 'index']);
            Route::get('/jurnal/siswa', [GuruJurnalController::class, 'siswaKelas']);
            Route::post('/jurnal/hadir', [GuruJurnalController::class, 'hadir']);
            Route::post('/jurnal/rapikan', [GuruJurnalController::class, 'rapikan']);
            Route::post('/jurnal', [GuruJurnalController::class, 'store']);

            Route::get('/kehadiran-gtk', [GuruHarianController::class, 'kehadiranGtkIndex']);
            Route::post('/kehadiran-gtk/hadir', [GuruHarianController::class, 'kehadiranGtkHadir']);
            Route::post('/kehadiran-gtk', [GuruHarianController::class, 'kehadiranGtkStore']);

            Route::get('/piket', [GuruHarianController::class, 'piketIndex']);
            Route::get('/piket/siswa', [GuruHarianController::class, 'piketSiswa']);
            Route::post('/piket', [GuruHarianController::class, 'piketStore']);

            Route::get('/pelanggaran', [GuruPelanggaranController::class, 'index']);
            Route::post('/pelanggaran', [GuruPelanggaranController::class, 'store']);
            Route::delete('/pelanggaran/{pelanggaranSiswa}', [GuruPelanggaranController::class, 'destroy']);

            Route::get('/permintaan-jadwal', [GuruHarianController::class, 'permintaanJadwalIndex']);
            Route::post('/permintaan-jadwal', [GuruHarianController::class, 'permintaanJadwalStore']);
            Route::delete('/permintaan-jadwal/{id}', [GuruHarianController::class, 'permintaanJadwalDestroy']);

            Route::get('/nilai/opsi', [GuruNilaiController::class, 'opsi']);
            Route::get('/nilai', [GuruNilaiController::class, 'index']);
            Route::post('/nilai/buat-capaian', [GuruNilaiController::class, 'buatCapaian']);
            Route::post('/nilai', [GuruNilaiController::class, 'store']);
            Route::get('/leger', [GuruNilaiController::class, 'leger']);
            Route::get('/rapor', [GuruNilaiController::class, 'raporIndex']);
            Route::post('/rapor/{id}', [GuruNilaiController::class, 'raporUpdate']);

            Route::get('/perangkat', [GuruPerangkatController::class, 'index']);
            Route::get('/keuangan', [GuruKeuanganController::class, 'index']);
            Route::get('/organisasi', [GuruPerangkatController::class, 'organisasiIndex']);
            Route::post('/organisasi/kegiatan', [GuruPerangkatController::class, 'organisasiKegiatanStore']);
            Route::post('/organisasi/anggota', [GuruPerangkatController::class, 'organisasiAnggotaStore']);
            Route::put('/organisasi/anggota/{id}', [GuruPerangkatController::class, 'organisasiAnggotaUpdate']);
            Route::delete('/organisasi/anggota/{id}', [GuruPerangkatController::class, 'organisasiAnggotaDestroy']);

            Route::post('/push-token', [GuruNotifikasiController::class, 'simpanToken']);
            Route::delete('/push-token', [GuruNotifikasiController::class, 'hapusToken']);
            Route::get('/sesi-hari-ini', [GuruNotifikasiController::class, 'sesiHariIni']);
        });

        Route::prefix('monitoring')->group(function (): void {
            Route::get('/eksekutif', [MonitoringPeranController::class, 'eksekutif']);
            Route::get('/keuangan', [MonitoringPeranController::class, 'keuangan']);
            Route::get('/kurikulum', [MonitoringPeranController::class, 'kurikulum']);
            Route::get('/kesiswaan', [MonitoringPeranController::class, 'kesiswaan']);
            Route::get('/tata-usaha', [MonitoringPeranController::class, 'tataUsaha']);
            Route::get('/akreditasi', [MonitoringPeranController::class, 'akreditasi']);
        });

        Route::get('/pengumuman', [PengumumanController::class, 'index']);
        Route::get('/kelola-pengumuman', [PengumumanController::class, 'kelolaIndex']);
        Route::post('/kelola-pengumuman', [PengumumanController::class, 'store']);
        Route::put('/kelola-pengumuman/{id}', [PengumumanController::class, 'update']);
        Route::delete('/kelola-pengumuman/{id}', [PengumumanController::class, 'destroy']);
        Route::post('/kelola-pengumuman/susun-ai', [PengumumanController::class, 'susunAi']);
        Route::get('/perpustakaan', [PerpustakaanController::class, 'index']);
        Route::post('/push-token', [GuruNotifikasiController::class, 'simpanToken']);
        Route::delete('/push-token', [GuruNotifikasiController::class, 'hapusToken']);

        Route::prefix('siswa')->group(function (): void {
            Route::get('/beranda', [SiswaPortalController::class, 'beranda']);
            Route::get('/presensi', [SiswaPortalController::class, 'presensi']);
            Route::get('/nilai', [SiswaPortalController::class, 'nilai']);
            Route::post('/nilai/catatan-orang-tua', [SiswaPortalController::class, 'simpanCatatanOrangTua']);
            Route::get('/ekstrakurikuler', [SiswaPortalController::class, 'ekstrakurikuler']);
            Route::get('/catatan', [SiswaPortalController::class, 'catatan']);
            Route::get('/keuangan', [SiswaPortalController::class, 'keuangan']);
            Route::get('/notifikasi', [SiswaPortalController::class, 'notifikasi']);
            Route::post('/notifikasi/baca', [SiswaPortalController::class, 'bacaNotifikasi']);
        });

        Route::prefix('ujian')->group(function (): void {
            Route::get('/opsi', [UjianMobileController::class, 'opsi']);
            Route::get('/', [UjianMobileController::class, 'index']);
            Route::post('/', [UjianMobileController::class, 'store']);
            Route::post('/template-ljk', [UjianMobileController::class, 'simpanTemplateLjk']);
            Route::get('/{ujian}', [UjianMobileController::class, 'show']);
            Route::post('/{ujian}/unggah-dokumen', [UjianMobileController::class, 'unggahDokumen']);
            Route::post('/{ujian}/ekstrak-kunci', [UjianMobileController::class, 'ekstrakKunci']);
            Route::put('/{ujian}/kunci', [UjianMobileController::class, 'simpanKunci']);
            Route::get('/{ujian}/peserta', [UjianMobileController::class, 'peserta']);
            Route::post('/{ujian}/scan-ljk', [UjianMobileController::class, 'scanLjk']);
            Route::get('/{ujian}/hasil', [UjianMobileController::class, 'hasil']);
            Route::post('/{ujian}/sinkron-remedial', [UjianMobileController::class, 'sinkronRemedial']);
        });
    });
});
