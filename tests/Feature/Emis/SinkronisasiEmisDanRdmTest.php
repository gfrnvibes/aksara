<?php

use App\Enums\JenisGtk;
use App\Enums\JenisMutasi;
use App\Enums\JenisOrangTua;
use App\Enums\JenisPenilaian;
use App\Enums\Semester;
use App\Enums\StatusKepegawaian;
use App\Enums\StatusSiswa;
use App\Filament\Pages\SinkronisasiEmis;
use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\MutasiSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Emis\SinkronisasiEmisGtk;
use App\Services\Emis\SinkronisasiEmisSiswa;
use App\Services\Nilai\EksporNilaiTemplateRdm;
use App\Services\Nilai\ImporNilaiTemplateRdm;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;

it('menganalisis dan menerapkan sinkronisasi siswa EMIS termasuk mutasi keluar, meninggal, dan reaktivasi', function () {
    $tahun = TahunAjaran::factory()->create(['is_aktif' => true]);
    $kelas7 = Kelas::factory()->create(['tingkat' => 7, 'nama' => 'Kelas VII', 'is_aktif' => true]);

    $siswaHilangMeninggal = Siswa::factory()->create([
        'nis' => '260099',
        'nisn' => '0109999999',
        'kelas_id' => $kelas7->id,
        'status' => StatusSiswa::Aktif,
        'nama_lengkap' => 'Siswa Meninggal',
    ]);

    $siswaReaktivasi = Siswa::factory()->create([
        'nis' => '260088',
        'nisn' => '0108888888',
        'kelas_id' => $kelas7->id,
        'status' => StatusSiswa::Pindah,
        'nama_lengkap' => 'Siswa Kembali',
    ]);

    $path = storage_path('app/private/test_emis_siswa.xlsx');
    @mkdir(dirname($path), 0755, true);

    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('Kelas 7 - Kelas VII');
    $writer->addRow(Row::fromValues([
        'No', 'Nama Lengkap', 'NISN', 'NIK', 'Tempat Lahir', 'Tanggal Lahir', 'Tingkat - Rombel',
        'Umur', 'Status', 'Jenis Kelamin', 'Alamat', 'No Telepon', 'Kebutuhan Khusus', 'Disabilitas',
        'Nomor KIP/PIP', 'Nama Ayah Kandung', 'Nama Ibu Kandung', 'Nama Wali',
    ]));
    $writer->addRow(Row::fromValues([
        1, 'TASYA AULA NAZA', '0109800632', "'3205206212100004", 'GARUT', '2010-12-22', 'Kelas 7 - Kelas VII',
        '16 th, 0 bln', 'Aktif', 'Perempuan', 'KP. CIARILEU', '', 'Tidak Ada', 'Tidak', 'KIP-12345', 'Diana Yusman', 'Lela Farida', 'Lela Farida',
    ]));
    $writer->addRow(Row::fromValues([
        2, 'Siswa Kembali', '0108888888', "'3205206212100009", 'GARUT', '2010-05-01', 'Kelas 7 - Kelas VII',
        '16 th', 'Aktif', 'Laki-laki', 'GARUT', '', '', '', '', 'Ayah Kembali', 'Ibu Kembali', '',
    ]));
    $writer->close();

    try {
        $service = app(SinkronisasiEmisSiswa::class);
        $analisis = $service->analisis($path);

        expect($analisis['total_baris'])->toBe(2)
            ->and($analisis['baru'])->toHaveCount(1)
            ->and($analisis['baru'][0]['nik'])->toBe('3205206212100004')
            ->and($analisis['reaktivasi'])->toHaveCount(1)
            ->and($analisis['hilang'])->toHaveCount(1);

        $ringkasan = $service->terapkan(
            $analisis,
            opsiHilang: [
                $siswaHilangMeninggal->id => ['aksi' => JenisMutasi::Meninggal->value, 'alasan' => 'Sakit'],
            ],
            opsiReaktivasi: [
                $siswaReaktivasi->id => true,
            ],
            tahunAjaranId: $tahun->id,
        );

        expect($ringkasan['ditambahkan'])->toBe(1)
            ->and($ringkasan['direaktivasi'])->toBe(1)
            ->and($ringkasan['mutasi_dicatat'])->toBe(1);

        $tasya = Siswa::query()->where('nisn', '0109800632')->first();
        expect($tasya)->not->toBeNull()
            ->and($tasya->nik)->toBe('3205206212100004')
            ->and($tasya->nis)->toBeNull()
            ->and($tasya->labelPilihan())->toBe('0109800632 - TASYA AULA NAZA')
            ->and($tasya->kebutuhan_khusus)->toBe('Tidak Ada')
            ->and($tasya->disabilitas)->toBe('Tidak')
            ->and($tasya->nomor_kip_pip)->toBe('KIP-12345')
            ->and($tasya->orangTua()->where('jenis', JenisOrangTua::Ayah)->value('nama'))->toBe('Diana Yusman')
            ->and($tasya->orangTua()->where('jenis', JenisOrangTua::Ibu)->value('nama'))->toBe('Lela Farida');

        expect($siswaHilangMeninggal->fresh()->status)->toBe(StatusSiswa::Keluar)
            ->and($siswaHilangMeninggal->fresh()->alasan_meninggalkan_sekolah)->toBe('Meninggal dunia: Sakit')
            ->and(MutasiSiswa::query()->where('siswa_id', $siswaHilangMeninggal->id)->value('jenis'))->toBe(JenisMutasi::Meninggal)
            ->and($siswaReaktivasi->fresh()->status)->toBe(StatusSiswa::Aktif);
    } finally {
        @unlink($path);
    }
});

it('menganalisis dan menerapkan sinkronisasi GTK EMIS untuk sheet Guru dan Tenaga Kependidikan', function () {
    $path = storage_path('app/private/test_emis_gtk.xlsx');
    @mkdir(dirname($path), 0755, true);

    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('Guru');
    $writer->addRow(Row::fromValues([
        'Nama Lengkap', 'NIK', 'NUPTK', 'Status Kepegawaian', 'NIP', 'Jenis Kelamin', 'Tempat Lahir',
        'Tanggal Lahir', 'Nomor Handphone', 'Email', 'Email Akun Madrasah Digital', 'Password Awal',
        'Tugas', 'Mata Pelajaran', 'Penempatan', 'Total JTM',
    ]));
    $writer->addRow(Row::fromValues([
        'IRMA NURMALASARI S.PD', "'3207144502900001", "'0020271362190002", 'Non PNS', '', 'Perempuan', 'CIAMIS',
        '1990-02-05', "'6282319572452", 'irma@example.com', 'irma@madrasah.kemenag.go.id', '', 'Guru Mapel', 'IPA', 'Satminkal', 10,
    ]));

    $writer->addNewSheetAndMakeItCurrent()->setName('Tenaga Kependidikan');
    $writer->addRow(Row::fromValues([
        'Nama Lengkap', 'NIK', 'NUPTK', 'Status Kepegawaian', 'NIP', 'Jenis Kelamin', 'Tempat Lahir',
        'Tanggal Lahir', 'Nomor Handphone', 'Email', 'Email Akun Madrasah Hebat', 'Tugas', 'Total JTM',
    ]));
    $writer->addRow(Row::fromValues([
        'ASEP SURYANA', "'3205201901950005", '', 'Non PNS', '', 'Laki-laki', 'GARUT',
        '1995-01-19', '', 'asep@example.com', '', '', '',
    ]));
    $writer->close();

    try {
        $service = app(SinkronisasiEmisGtk::class);
        $analisis = $service->analisis($path);

        expect($analisis['total_baris'])->toBe(2)
            ->and($analisis['sheet_terbaca'])->toBe(['Guru', 'Tenaga Kependidikan'])
            ->and($analisis['baru'])->toHaveCount(2);

        $ringkasan = $service->terapkan($analisis);
        expect($ringkasan['ditambahkan'])->toBe(2);

        $irma = Gtk::query()->where('nuptk', '0020271362190002')->first();
        expect($irma)->not->toBeNull()
            ->and($irma->nik)->toBe('3207144502900001')
            ->and($irma->nomor_hp)->toBe('082319572452')
            ->and($irma->email_madrasah)->toBe('irma@madrasah.kemenag.go.id')
            ->and($irma->mata_pelajaran_emis)->toBe('IPA')
            ->and($irma->penempatan)->toBe('Satminkal')
            ->and($irma->total_jtm)->toBe(10)
            ->and($irma->jenis_gtk)->toBe(JenisGtk::Guru)
            ->and($irma->status_kepegawaian)->toBe(StatusKepegawaian::TidakTetap);

        $asep = Gtk::query()->where('nik', '3205201901950005')->first();
        expect($asep)->not->toBeNull()
            ->and($asep->jenis_gtk)->toBe(JenisGtk::TenagaKependidikan);
    } finally {
        @unlink($path);
    }
});

it('mengekspor template RDM dengan Nama di kolom A2 dan menyinkronkan rdm_id serta NIS saat impor template kosong', function () {
    $tahun = TahunAjaran::factory()->create(['is_aktif' => true]);
    $kelas = Kelas::factory()->create(['tingkat' => 7, 'nama' => 'VII.A', 'is_aktif' => true]);
    $mapel = MataPelajaran::factory()->create(['nama' => 'Ilmu Pengetahuan Sosial', 'kkm' => 75]);

    $siswa = Siswa::factory()->create([
        'nis' => null,
        'nisn' => '0109800632',
        'kelas_id' => $kelas->id,
        'status' => StatusSiswa::Aktif,
        'nama_lengkap' => 'TASYA AULA NAZA',
        'rdm_id' => null,
    ]);

    $ekspor = app(EksporNilaiTemplateRdm::class)->ekspor(
        $tahun->id,
        Semester::Ganjil,
        $kelas->id,
        $mapel->id,
        JenisPenilaian::Sas,
    );

    try {
        $reader = new Reader;
        $reader->open($ekspor['path']);
        $baris2 = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $idx => $row) {
                if ($idx === 2) {
                    $baris2 = $row->toArray();
                    break 2;
                }
            }
        }
        $reader->close();

        expect($baris2[0] ?? null)->toBe('Nama')
            ->and($baris2[3] ?? null)->toBe('Kelas/Mapel:');
    } finally {
        @unlink($ekspor['path']);
    }

    // Uji impor template RDM kosong untuk sinkronisasi rdm_id dan NIS asli RDM
    $rdmPath = storage_path('app/private/test_rdm_kosong.xlsx');
    $writer = new Writer;
    $writer->openToFile($rdmPath);
    $writer->getCurrentSheet()->setName('SAS 1');
    $writer->addRow(Row::fromValues(['Template SAS']));
    $writer->addRow(Row::fromValues(['Nama', '', '', 'Kelas/Mapel:', 'VII.A/Ilmu Pengetahuan Sosial']));
    $writer->addRow(Row::fromValues(['Materi', '']));
    $writer->addRow(Row::fromValues(['']));
    $writer->addRow(Row::fromValues(['']));
    $writer->addRow(Row::fromValues(['No', 'ID Siswa', 'NIS', 'Nisn', 'Nama', 'Nilai']));
    $writer->addRow(Row::fromValues([1, 'TWFBb2RqTzJYemZ2NW8yWDlweHI2QT09', '260017', '0109800632', 'TASYA AULA NAZA', '']));
    $writer->close();

    try {
        $hasil = app(ImporNilaiTemplateRdm::class)->impor($rdmPath, $tahun->id, Semester::Ganjil, $kelas->id, $mapel->id);

        expect($hasil['rdm_id_disinkronkan'])->toBe(1)
            ->and($siswa->fresh()->rdm_id)->toBe('TWFBb2RqTzJYemZ2NW8yWDlweHI2QT09')
            ->and($siswa->fresh()->nis)->toBe('260017');
    } finally {
        @unlink($rdmPath);
    }
});

it('mendukung analisis multiple file Excel EMIS siswa sekaligus dan menghindari duplikat', function () {
    $kelas7 = Kelas::factory()->create(['tingkat' => 7, 'nama' => 'Kelas VII', 'is_aktif' => true]);
    $kelas8 = Kelas::factory()->create(['tingkat' => 8, 'nama' => 'Kelas VIII', 'is_aktif' => true]);

    $path1 = storage_path('app/private/test_emis_multi_7.xlsx');
    $path2 = storage_path('app/private/test_emis_multi_8.xlsx');
    @mkdir(dirname($path1), 0755, true);

    $headers = ['No', 'Nama Lengkap', 'NISN', 'NIK', 'Tempat Lahir', 'Tanggal Lahir', 'Tingkat - Rombel', 'Umur', 'Status', 'Jenis Kelamin'];

    $w1 = new Writer;
    $w1->openToFile($path1);
    $w1->getCurrentSheet()->setName('Kelas 7 - Kelas VII');
    $w1->addRow(Row::fromValues($headers));
    $w1->addRow(Row::fromValues([1, 'SISWA TUJUH', '0111111111', "'3205000000000001", 'GARUT', '2012-01-01', 'Kelas 7 - Kelas VII', '14 th', 'Aktif', 'Laki-laki']));
    $w1->close();

    $w2 = new Writer;
    $w2->openToFile($path2);
    $w2->getCurrentSheet()->setName('Kelas 8 - Kelas VIII');
    $w2->addRow(Row::fromValues($headers));
    $w2->addRow(Row::fromValues([1, 'SISWA DELAPAN', '0222222222', "'3205000000000002", 'GARUT', '2011-01-01', 'Kelas 8 - Kelas VIII', '15 th', 'Aktif', 'Perempuan']));
    $w2->close();

    try {
        $service = app(SinkronisasiEmisSiswa::class);
        $analisis = $service->analisis([$path1, $path2]);

        expect($analisis['total_baris'])->toBe(2)
            ->and($analisis['baru'])->toHaveCount(2)
            ->and($analisis['baru'][0]['kelas_id'])->toBe($kelas7->id)
            ->and($analisis['baru'][1]['kelas_id'])->toBe($kelas8->id)
            ->and($analisis['baru'][0]['catat_pindah_masuk'])->toBeFalse()
            ->and($analisis['baru'][1]['catat_pindah_masuk'])->toBeFalse();
    } finally {
        @unlink($path1);
        @unlink($path2);
    }
});

it('memisahkan siswa tidak aktif di EMIS ke mutasi dengan default pindah keluar', function () {
    $tahun = TahunAjaran::factory()->create(['is_aktif' => true]);
    Kelas::factory()->create(['tingkat' => 8, 'nama' => 'Kelas VIII', 'is_aktif' => true]);

    $path = storage_path('app/private/test_emis_tidak_aktif.xlsx');
    @mkdir(dirname($path), 0755, true);

    $headers = ['No', 'Nama Lengkap', 'NISN', 'NIK', 'Tempat Lahir', 'Tanggal Lahir', 'Tingkat - Rombel', 'Umur', 'Status', 'Jenis Kelamin'];

    $w = new Writer;
    $w->openToFile($path);
    $w->getCurrentSheet()->setName('Tidak Aktif');
    $w->addRow(Row::fromValues($headers));
    $w->addRow(Row::fromValues([1, 'SISWA PINDAH', '0333333333', "'3205000000000003", 'GARUT', '2011-02-02', 'Kelas 8 - Kelas VIII', '15 th', 'Tidak Aktif', 'Laki-laki']));
    $w->close();

    try {
        $service = app(SinkronisasiEmisSiswa::class);
        $analisis = $service->analisis($path);

        expect($analisis['baru'])->toBeEmpty()
            ->and($analisis['tidak_aktif'])->toHaveCount(1);

        $ringkasan = $service->terapkan($analisis, tahunAjaranId: $tahun->id);

        expect($ringkasan['mutasi_dicatat'])->toBe(1);

        $siswa = Siswa::query()->where('nisn', '0333333333')->first();
        expect($siswa)->not->toBeNull()
            ->and($siswa->status)->toBe(StatusSiswa::Pindah)
            ->and(MutasiSiswa::query()->where('siswa_id', $siswa->id)->value('jenis'))->toBe(JenisMutasi::Pindah);
    } finally {
        @unlink($path);
    }
});

it('menormalisasi nama kelas EMIS yang tidak konsisten agar tidak membuat kelas duplikat', function () {
    $kelas9 = Kelas::factory()->create(['tingkat' => 9, 'nama' => 'IX', 'is_aktif' => true]);
    $kelas8a = Kelas::factory()->create(['tingkat' => 8, 'nama' => 'VIII-A', 'is_aktif' => true]);

    expect(SinkronisasiEmisSiswa::normalisasiNamaKelas('Kelas 9 - 9')['nama_standar'])->toBe('IX')
        ->and(SinkronisasiEmisSiswa::normalisasiNamaKelas('Kelas 9 - IX')['nama_standar'])->toBe('IX')
        ->and(SinkronisasiEmisSiswa::normalisasiNamaKelas('Kelas 8 - 8')['nama_standar'])->toBe('VIII')
        ->and(SinkronisasiEmisSiswa::normalisasiNamaKelas('Kelas 8 - VIII.A')['nama_standar'])->toBe('VIII-A')
        ->and(SinkronisasiEmisSiswa::normalisasiNamaKelas('Kelas 8 - 8A')['nama_standar'])->toBe('VIII-A')
        ->and(SinkronisasiEmisSiswa::normalisasiNamaKelas('Kelas 7 - Kelas VII')['nama_standar'])->toBe('VII');

    $path = storage_path('app/private/test_emis_kelas_inkonsisten.xlsx');
    @mkdir(dirname($path), 0755, true);

    $headers = ['No', 'Nama Lengkap', 'NISN', 'NIK', 'Tempat Lahir', 'Tanggal Lahir', 'Tingkat - Rombel', 'Umur', 'Status', 'Jenis Kelamin'];

    $w = new Writer;
    $w->openToFile($path);
    $w->getCurrentSheet()->setName('Semua');
    $w->addRow(Row::fromValues($headers));
    $w->addRow(Row::fromValues([1, 'SISWA SEMBILAN ANGKA', '0444444441', "'3205000000000011", 'GARUT', '2010-01-01', 'Kelas 9 - 9', '16 th', 'Aktif', 'Laki-laki']));
    $w->addRow(Row::fromValues([2, 'SISWA DELAPAN A', '0444444442', "'3205000000000012", 'GARUT', '2011-01-01', 'Kelas 8 - 8.A', '15 th', 'Aktif', 'Perempuan']));
    $w->close();

    try {
        $service = app(SinkronisasiEmisSiswa::class);
        $analisis = $service->analisis($path);

        expect($analisis['baru'][0]['kelas_id'])->toBe($kelas9->id)
            ->and($analisis['baru'][1]['kelas_id'])->toBe($kelas8a->id);
    } finally {
        @unlink($path);
    }
});

it('menghasilkan NIS otomatis berurutan per angkatan (VII=26, VIII=25, IX=24, pindahan=tahun diterima)', function () {
    $k7 = Kelas::factory()->create(['tingkat' => 7, 'nama' => 'VII', 'is_aktif' => true]);
    $k8 = Kelas::factory()->create(['tingkat' => 8, 'nama' => 'VIII', 'is_aktif' => true]);
    $k9 = Kelas::factory()->create(['tingkat' => 9, 'nama' => 'IX', 'is_aktif' => true]);

    Siswa::factory()->create(['nis' => '260017', 'nisn' => '0555555551', 'kelas_id' => $k7->id]);

    $s7 = Siswa::factory()->create(['nis' => null, 'nisn' => '0555555552', 'kelas_id' => $k7->id]);
    $s8 = Siswa::factory()->create(['nis' => null, 'nisn' => '0555555553', 'kelas_id' => $k8->id]);
    $s9 = Siswa::factory()->create(['nis' => null, 'nisn' => '0555555554', 'kelas_id' => $k9->id]);
    $s9Pindahan = Siswa::factory()->create([
        'nis' => null,
        'nisn' => '0555555555',
        'kelas_id' => $k9->id,
        'pindahan_dari' => 'MTs Lain',
        'tanggal_diterima' => '2026-07-15',
    ]);

    expect($s7->tahunAngkatanUntukNis(2026))->toBe(2026)
        ->and($s8->tahunAngkatanUntukNis(2026))->toBe(2025)
        ->and($s9->tahunAngkatanUntukNis(2026))->toBe(2024)
        ->and($s9Pindahan->tahunAngkatanUntukNis(2026))->toBe(2026)
        ->and(Siswa::generateNisBerikutnya($s7->tahunAngkatanUntukNis(2026)))->toBe('260018')
        ->and(Siswa::generateNisBerikutnya($s8->tahunAngkatanUntukNis(2026)))->toBe('250001')
        ->and(Siswa::generateNisBerikutnya($s9->tahunAngkatanUntukNis(2026)))->toBe('240001');
});

it('mengizinkan super admin membuka halaman Sinkronisasi EMIS', function () {
    $role = Role::firstOrCreate(['name' => config('filament-shield.super_admin.name')]);
    $admin = User::factory()->create();
    $admin->assignRole($role);

    $this->actingAs($admin)
        ->get(SinkronisasiEmis::getUrl(panel: 'admin'))
        ->assertSuccessful()
        ->assertSee('Sinkronisasi EMIS');
});
