<?php

use App\Enums\JenisPenilaian;
use App\Enums\Kurikulum;
use App\Enums\Semester;
use App\Models\DetailNilaiSiswa;
use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\PembagianMengajar;
use App\Models\PenilaianMapel;
use App\Models\Rapor;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Kurikulum\KalkulatorNilaiMerdeka;
use App\Services\Nilai\EksporNilaiTemplateRdm;
use App\Services\Nilai\ImporNilaiTemplateRdm;
use Laravel\Sanctum\Sanctum;

it('computes weighted Nilai Akhir from Sumatif and SAS and syncs to NilaiRapor', function () {
    $tahun = TahunAjaran::factory()->aktif()->create([
        'kurikulum' => Kurikulum::MerdekaKbc,
        'bobot_sumatif' => 50,
        'bobot_sas' => 50,
    ]);
    $kelas = Kelas::factory()->create();
    $mapel = MataPelajaran::factory()->create(['kkm' => 75]);
    $siswa = Siswa::factory()->create(['kelas_id' => $kelas->id]);

    $sum1 = PenilaianMapel::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'semester' => Semester::Ganjil,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'jenis' => JenisPenilaian::Sumatif,
        'nomor' => 1,
        'materi' => 'Bilangan Bulat',
        'kktp' => 75,
    ]);
    DetailNilaiSiswa::query()->create(['penilaian_mapel_id' => $sum1->id, 'siswa_id' => $siswa->id, 'nilai' => 80]);

    $sum2 = PenilaianMapel::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'semester' => Semester::Ganjil,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'jenis' => JenisPenilaian::Sumatif,
        'nomor' => 2,
        'materi' => 'Pecahan',
        'kktp' => 75,
    ]);
    DetailNilaiSiswa::query()->create(['penilaian_mapel_id' => $sum2->id, 'siswa_id' => $siswa->id, 'nilai' => 90]);

    $sas = PenilaianMapel::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'semester' => Semester::Ganjil,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'jenis' => JenisPenilaian::Sas,
        'nomor' => 1,
        'materi' => 'Semester Ganjil',
    ]);
    DetailNilaiSiswa::query()->create(['penilaian_mapel_id' => $sas->id, 'siswa_id' => $siswa->id, 'nilai' => 75]);

    $kalkulator = app(KalkulatorNilaiMerdeka::class);
    $diperbarui = $kalkulator->sinkronkanNilaiAkhir($tahun->id, Semester::Ganjil, $kelas->id, $mapel->id, [$siswa->id], 75);

    expect($diperbarui)->toBe(1);

    $rapor = Rapor::query()->where('siswa_id', $siswa->id)->firstOrFail();
    $nilaiRapor = NilaiRapor::query()->where('rapor_id', $rapor->id)->where('mata_pelajaran_id', $mapel->id)->firstOrFail();
    // Rata Sumatif = (80 + 90) / 2 = 85; NA = round((85 * 50 + 75 * 50) / 100) = 80
    expect($nilaiRapor->nilai_akhir)->toBe(80);
});

it('exports and imports Sumatif and SAS Excel templates cleanly', function () {
    $tahun = TahunAjaran::factory()->aktif()->create(['kurikulum' => Kurikulum::Merdeka]);
    $kelas = Kelas::factory()->create(['nama' => 'VII.A']);
    $mapel = MataPelajaran::factory()->create(['nama' => 'Ilmu Pengetahuan Sosial', 'kkm' => 75]);
    $siswa = Siswa::factory()->create([
        'kelas_id' => $kelas->id,
        'nis' => '1001',
        'nisn' => '0099887766',
        'rdm_id' => 'RDM-TOKEN-001',
    ]);

    $sum1 = PenilaianMapel::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'semester' => Semester::Ganjil,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'jenis' => JenisPenilaian::Sumatif,
        'nomor' => 1,
        'materi' => 'Interaksi Sosial',
        'kktp' => 78,
    ]);
    DetailNilaiSiswa::query()->create(['penilaian_mapel_id' => $sum1->id, 'siswa_id' => $siswa->id, 'nilai' => 88]);

    $ekspor = app(EksporNilaiTemplateRdm::class)->ekspor($tahun->id, Semester::Ganjil, $kelas->id, $mapel->id, JenisPenilaian::Sumatif);
    expect(file_exists($ekspor['path']))->toBeTrue();

    // Hapus nilai lama lalu import balik dari file export
    DetailNilaiSiswa::query()->delete();
    PenilaianMapel::query()->delete();

    $hasil = app(ImporNilaiTemplateRdm::class)->impor($ekspor['path'], $tahun->id, Semester::Ganjil, $kelas->id, $mapel->id);
    @unlink($ekspor['path']);

    expect($hasil['sheet_diproses'])->toBe(1)
        ->and($hasil['nilai_tersimpan'])->toBe(1)
        ->and($hasil['nilai_akhir_diperbarui'])->toBe(1);

    $imported = PenilaianMapel::query()->where('jenis', JenisPenilaian::Sumatif)->where('nomor', 1)->firstOrFail();
    expect($imported->materi)->toBe('Interaksi Sosial')
        ->and($imported->kktp)->toBe(78);
});

it('saves Sumatif and SAS via GuruNilaiController API and locks Nilai Akhir for teachers', function () {
    $tahun = TahunAjaran::factory()->aktif()->create(['kurikulum' => Kurikulum::MerdekaKbc]);
    $kelas = Kelas::factory()->create();
    $mapel = MataPelajaran::factory()->create(['kkm' => 75]);
    $user = User::factory()->create();
    $gtk = Gtk::factory()->create(['user_id' => $user->id, 'is_aktif' => true]);
    PembagianMengajar::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'gtk_id' => $gtk->id,
    ]);
    $siswa = Siswa::factory()->create(['kelas_id' => $kelas->id]);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/guru/nilai', [
        'tahun_ajaran_id' => $tahun->id,
        'semester' => Semester::Ganjil->value,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'kkm' => 75,
        'sumatif' => [
            ['nomor' => 1, 'materi' => 'Bab 1', 'kktp' => 75, 'nilai' => [(string) $siswa->id => 80]],
        ],
        'sas' => [
            'materi' => 'Ujian Akhir',
            'nilai' => [(string) $siswa->id => 90],
        ],
        'baris' => [
            ['siswa_id' => $siswa->id, 'nilai_akhir' => 10, 'capaian_kompetensi' => 'Baik sekali'],
        ],
    ])->assertOk();

    $res = $this->getJson("/api/v1/guru/nilai?tahun_ajaran_id={$tahun->id}&semester=1&kelas_id={$kelas->id}&mata_pelajaran_id={$mapel->id}")
        ->assertOk()
        ->json();

    expect($res['pakai_sumatif_sas'])->toBeTrue()
        ->and($res['siswa'][0]['rata_sumatif'])->toBe(80)
        ->and($res['siswa'][0]['nilai_sas'])->toBe(90)
        ->and($res['siswa'][0]['nilai_akhir'])->toBe(85);
});
