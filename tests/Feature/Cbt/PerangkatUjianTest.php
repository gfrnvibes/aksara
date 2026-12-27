<?php

use App\Enums\Semester;
use App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource;
use App\Filament\Ujian\Resources\KegiatanUjians\Pages\KelolaJadwalPengawas;
use App\Filament\Ujian\Resources\KegiatanUjians\Pages\PerangkatUjian;
use App\Filament\Ujian\Resources\Soals\SoalResource;
use App\Filament\Ujian\Resources\Ujians\UjianResource;
use App\Http\Controllers\CetakPerangkatUjianController;
use App\Models\Gtk;
use App\Models\JadwalUjian;
use App\Models\KegiatanUjian;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PembagianMengajar;
use App\Models\PesertaUjian;
use App\Models\RuangUjian;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Filament::setCurrentPanel('ujian');
});

it('manages panitia, berita acara, buku tamu, and prints all perangkat ujian documents', function () {
    $tahunAjaran = TahunAjaran::factory()->create(['is_aktif' => true]);
    $admin = User::factory()->create()->assignRole(config('filament-shield.super_admin.name'));
    $gtkA = Gtk::factory()->create(['nama' => 'Ustadz Ahmad', 'is_aktif' => true]);
    $gtkB = Gtk::factory()->create(['nama' => 'Ustadzah Fatimah', 'is_aktif' => true]);

    $kegiatan = KegiatanUjian::query()->create([
        'nama' => 'PAS Ganjil 2026/2027',
        'tahun_ajaran_id' => $tahunAjaran->id,
        'semester' => Semester::Ganjil,
        'tanggal_mulai' => '2026-12-07',
        'tanggal_selesai' => '2026-12-12',
        'ketua_panitia_id' => $gtkA->id,
    ]);

    $ruang1 = RuangUjian::query()->create(['kegiatan_ujian_id' => $kegiatan->id, 'kode' => 'R01', 'nama' => 'Ruang 01', 'urutan' => 1, 'kolom' => 4]);
    $ruang2 = RuangUjian::query()->create(['kegiatan_ujian_id' => $kegiatan->id, 'kode' => 'R02', 'nama' => 'Ruang 02', 'urutan' => 2, 'kolom' => 4]);

    $mapel = MataPelajaran::factory()->create(['nama' => 'Matematika']);
    $ujian = Ujian::factory()->create([
        'tahun_ajaran_id' => $tahunAjaran->id,
        'kegiatan_ujian_id' => $kegiatan->id,
        'mata_pelajaran_id' => $mapel->id,
        'tingkat' => 7,
        'kkm' => 75,
    ]);
    $siswa = Siswa::factory()->create();
    PesertaUjian::query()->create(['ujian_id' => $ujian->id, 'siswa_id' => $siswa->id, 'paket' => 'A', 'nilai' => 85]);

    actingAs($admin);

    Livewire::test(KelolaJadwalPengawas::class, ['record' => $kegiatan->id])
        ->callAction('tambahSesi', [
            'tanggal' => '2026-12-07',
            'jam_mulai' => '07:30',
            'jam_selesai' => '09:00',
            'is_istirahat' => false,
            'ujian_id' => $ujian->id,
            'nama_mapel' => 'Matematika',
            'tingkat' => 7,
        ])
        ->assertHasNoActionErrors();

    $jadwal = JadwalUjian::query()->where('kegiatan_ujian_id', $kegiatan->id)->firstOrFail();

    Livewire::test(KelolaJadwalPengawas::class, ['record' => $kegiatan->id])
        ->callAction('aturPengawas', ['gtk_id' => $gtkA->id], ['jadwal_id' => $jadwal->id, 'ruang_id' => $ruang1->id])
        ->assertHasNoActionErrors()
        ->callAction('aturPengawas', ['gtk_id' => $gtkB->id], ['jadwal_id' => $jadwal->id, 'ruang_id' => $ruang2->id])
        ->assertHasNoActionErrors();

    Livewire::test(KelolaJadwalPengawas::class, ['record' => $kegiatan->id])
        ->callAction('aturPengawas', ['gtk_id' => $gtkA->id], ['jadwal_id' => $jadwal->id, 'ruang_id' => $ruang2->id])
        ->assertHasActionErrors(['gtk_id']);

    Livewire::test(PerangkatUjian::class, ['record' => $kegiatan->id])
        ->callAction('tambahPanitia', ['gtk_id' => $gtkA->id, 'jabatan' => 'Ketua Panitia'])
        ->assertHasNoActionErrors()
        ->callAction('aturTataTertib', [
            'tata_tertib_peserta' => '1. Hadir tepat waktu.',
            'tata_tertib_pengawas' => '1. Jaga ketertiban ruang.',
        ])
        ->assertHasNoActionErrors()
        ->callAction('isiBeritaAcara', [
            'jumlah_hadir' => 28,
            'jumlah_tidak_hadir' => 2,
            'catatan_kejadian' => 'Lancar.',
        ], ['jadwal_id' => $jadwal->id, 'ruang_id' => $ruang1->id])
        ->assertHasNoActionErrors()
        ->callAction('tambahBukuTamu', [
            'tanggal' => '2026-12-07',
            'nama_tamu' => 'Pengawas Madrasah',
            'jabatan_instansi' => 'Kemenag',
            'keperluan_catatan' => 'Monitoring hari pertama',
        ])
        ->assertHasNoActionErrors()
        ->callAction('simpanEvaluasi', [
            'evaluasi_pelaksanaan' => 'Seluruh sesi berjalan tertib.',
        ])
        ->assertHasNoActionErrors();

    foreach (CetakPerangkatUjianController::DOKUMEN as $dokumen) {
        get(route('ujian.perangkat.cetak', ['kegiatan' => $kegiatan, 'dokumen' => $dokumen]))
            ->assertOk();
    }
});

it('forbids unauthorized users from printing perangkat ujian documents', function () {
    $tahunAjaran = TahunAjaran::factory()->create(['is_aktif' => true]);
    $kegiatan = KegiatanUjian::query()->create([
        'nama' => 'PTS Genap',
        'tahun_ajaran_id' => $tahunAjaran->id,
        'semester' => Semester::Genap,
    ]);
    $userTanpaIzin = User::factory()->create();

    actingAs($userTanpaIzin);

    get(route('ujian.perangkat.cetak', ['kegiatan' => $kegiatan, 'dokumen' => 'laporan']))
        ->assertForbidden();
});

it('generates official exam slots, separates resmi vs harian for teachers, and grants super admin full access', function () {
    $tahunAjaran = TahunAjaran::factory()->create(['is_aktif' => true]);
    $superAdmin = User::factory()->create()->assignRole(config('filament-shield.super_admin.name'));
    $mapel = MataPelajaran::factory()->create(['nama' => 'Bahasa Indonesia']);
    $kegiatan = KegiatanUjian::query()->create([
        'nama' => 'ASAS Ganjil',
        'tahun_ajaran_id' => $tahunAjaran->id,
        'semester' => Semester::Ganjil,
    ]);

    actingAs($superAdmin);

    expect(SoalResource::canViewAny())->toBeTrue()
        ->and(UjianResource::canViewAny())->toBeTrue()
        ->and(KegiatanUjianResource::canViewAny())->toBeTrue();

    Livewire::test(PerangkatUjian::class, ['record' => $kegiatan->id])
        ->callAction('generateSlotUjian', [
            'mata_pelajaran_ids' => [$mapel->id],
            'tingkat_list' => [7, 8],
            'tanggal' => '2026-12-08',
            'durasi_menit' => 90,
            'kkm' => 75,
            'jumlah_paket' => 2,
        ])
        ->assertHasNoActionErrors();

    expect(Ujian::query()->where('kegiatan_ujian_id', $kegiatan->id)->where('kategori', Ujian::KATEGORI_RESMI)->count())->toBe(2);

    $slot7 = Ujian::query()->where('kegiatan_ujian_id', $kegiatan->id)->where('tingkat', 7)->firstOrFail();

    $guru = User::factory()->create();
    $gtkGuru = Gtk::factory()->create(['user_id' => $guru->id, 'is_aktif' => true]);
    $kelas7 = Kelas::factory()->create(['tingkat' => 7]);
    PembagianMengajar::factory()->create([
        'tahun_ajaran_id' => $tahunAjaran->id,
        'gtk_id' => $gtkGuru->id,
        'kelas_id' => $kelas7->id,
        'mata_pelajaran_id' => $mapel->id,
    ]);

    actingAs($guru);

    expect(UjianResource::canEdit($slot7))->toBeTrue()
        ->and(UjianResource::canDelete($slot7))->toBeFalse();

    $ujianHarian = Ujian::factory()->create([
        'tahun_ajaran_id' => $tahunAjaran->id,
        'kategori' => Ujian::KATEGORI_HARIAN,
        'mata_pelajaran_id' => $mapel->id,
        'tingkat' => 7,
        'user_id' => $guru->id,
    ]);

    expect(UjianResource::canDelete($ujianHarian))->toBeTrue();
});
