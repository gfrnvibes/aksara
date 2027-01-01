<?php

namespace Database\Seeders;

use App\Enums\Agama;
use App\Enums\Hari;
use App\Enums\JenisGtk;
use App\Enums\JenisKelamin;
use App\Enums\JenisPenilaian;
use App\Enums\Kurikulum;
use App\Enums\Semester;
use App\Enums\SifatSurat;
use App\Enums\StatusKepegawaian;
use App\Enums\StatusSiswa;
use App\Enums\StatusSuratMasuk;
use App\Models\AnggotaOrganisasi;
use App\Models\DetailNilaiSiswa;
use App\Models\Ekstrakurikuler;
use App\Models\Gtk;
use App\Models\IsiJadwal;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PelanggaranSiswa;
use App\Models\PembagianMengajar;
use App\Models\Pengumuman;
use App\Models\PenilaianMapel;
use App\Models\PresensiSiswa;
use App\Models\PrestasiSiswa;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\SuratMasuk;
use App\Models\TabunganSiswa;
use App\Models\TagihanSiswa;
use App\Models\TahunAjaran;
use App\Models\TransaksiKeuangan;
use App\Models\User;
use App\Services\Kurikulum\KalkulatorNilaiMerdeka;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public const string DEMO_PASSWORD = 'demo1234';

    /**
     * Daftar akun demo siap pakai untuk ditampilkan di halaman login saat APP_DEMO=true.
     *
     * @return list<array{peran: string, email: string, password: string, panel: string}>
     */
    public static function daftarAkunDemo(): array
    {
        return [
            ['peran' => 'Admin / Operator', 'email' => 'admin@demo.aksara.id', 'password' => self::DEMO_PASSWORD, 'panel' => '/admin'],
            ['peran' => 'Kepala Madrasah', 'email' => 'kepala@demo.aksara.id', 'password' => self::DEMO_PASSWORD, 'panel' => '/admin'],
            ['peran' => 'Guru & Wali Kelas', 'email' => 'guru@demo.aksara.id', 'password' => self::DEMO_PASSWORD, 'panel' => '/guru'],
            ['peran' => 'Bendahara', 'email' => 'bendahara@demo.aksara.id', 'password' => self::DEMO_PASSWORD, 'panel' => '/bendahara'],
            ['peran' => 'Tim Akreditasi', 'email' => 'akreditasi@demo.aksara.id', 'password' => self::DEMO_PASSWORD, 'panel' => '/akreditasi'],
        ];
    }

    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            MasterDataSeeder::class,
        ]);

        JamPelajaran::isiBawaan();

        $faker = Faker::create('id_ID');
        $faker->seed(20261230);

        $tahun = TahunAjaran::query()->where('is_aktif', true)->firstOrFail();
        $tahun->update([
            'kurikulum' => Kurikulum::MerdekaKbc,
            'bobot_sumatif' => 50,
            'bobot_sas' => 50,
        ]);

        $semester = Semester::berdasarkanTanggal(now('Asia/Jakarta'));

        // 1. Akun Admin Demo
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@demo.aksara.id'],
            ['name' => 'Administrator Demo', 'password' => self::DEMO_PASSWORD, 'email_verified_at' => now()],
        );
        $admin->syncRoles([config('filament-shield.super_admin.name')]);

        // 2. Data GTK & Akun Peran
        $gtkSpecs = [
            ['nama' => 'Drs. H. Ahmad Hidayat, M.Pd.', 'jk' => JenisKelamin::LakiLaki, 'jenis' => JenisGtk::Guru, 'jabatan' => 'Kepala Madrasah', 'email' => 'kepala@demo.aksara.id', 'role' => RoleSeeder::KEPALA_MADRASAH, 'kode' => 1],
            ['nama' => 'Siti Rahmawati, S.Pd.', 'jk' => JenisKelamin::Perempuan, 'jenis' => JenisGtk::Guru, 'jabatan' => 'Guru Mapel', 'email' => 'guru@demo.aksara.id', 'role' => null, 'kode' => 2],
            ['nama' => 'Dedi Kurniawan, S.Pd.I.', 'jk' => JenisKelamin::LakiLaki, 'jenis' => JenisGtk::Guru, 'jabatan' => 'Wakamad Kurikulum', 'email' => 'kurikulum@demo.aksara.id', 'role' => RoleSeeder::WK_KURIKULUM, 'kode' => 3],
            ['nama' => 'Nurlaila Fauziah, S.E.', 'jk' => JenisKelamin::Perempuan, 'jenis' => JenisGtk::TenagaKependidikan, 'jabatan' => 'Bendahara', 'email' => 'bendahara@demo.aksara.id', 'role' => 'bendahara', 'kode' => 4],
            ['nama' => 'Muhammad Yusuf, S.Ag.', 'jk' => JenisKelamin::LakiLaki, 'jenis' => JenisGtk::Guru, 'jabatan' => 'Wakamad Kesiswaan', 'email' => 'kesiswaan@demo.aksara.id', 'role' => RoleSeeder::WK_KESISWAAN, 'kode' => 5],
            ['nama' => 'Rina Marlina, S.Kom.', 'jk' => JenisKelamin::Perempuan, 'jenis' => JenisGtk::TenagaKependidikan, 'jabatan' => 'Kepala Tata Usaha', 'email' => 'tu@demo.aksara.id', 'role' => RoleSeeder::TATA_USAHA, 'kode' => 6],
            ['nama' => 'Hendra Wijaya, S.Pd.', 'jk' => JenisKelamin::LakiLaki, 'jenis' => JenisGtk::Guru, 'jabatan' => 'Tim Akreditasi', 'email' => 'akreditasi@demo.aksara.id', 'role' => RoleSeeder::TIM_AKREDITASI, 'kode' => 7],
            ['nama' => 'Laila Sari, S.Pd.', 'jk' => JenisKelamin::Perempuan, 'jenis' => JenisGtk::Guru, 'jabatan' => 'Guru Mapel', 'email' => 'laila@demo.aksara.id', 'role' => null, 'kode' => 8],
        ];

        $gtks = [];
        foreach ($gtkSpecs as $spec) {
            $user = User::query()->firstOrCreate(
                ['email' => $spec['email']],
                ['name' => $spec['nama'], 'password' => self::DEMO_PASSWORD, 'email_verified_at' => now()],
            );
            if ($spec['role'] !== null) {
                $user->syncRoles([$spec['role']]);
            }

            $gtk = Gtk::query()->firstOrCreate(
                ['email' => $spec['email']],
                [
                    'nama' => $spec['nama'],
                    'jenis_kelamin' => $spec['jk'],
                    'jenis_gtk' => $spec['jenis'],
                    'status_kepegawaian' => StatusKepegawaian::TetapYayasan,
                    'jabatan' => $spec['jabatan'],
                    'nomor_kode' => $spec['kode'],
                    'nomor_hp' => '0812'.$faker->numerify('########'),
                    'nuptk' => $faker->numerify('################'),
                    'is_aktif' => true,
                ],
            );
            if ($gtk->user_id !== $user->id) {
                $gtk->user_id = $user->id;
                $gtk->save();
            }
            $gtks[$spec['email']] = $gtk;
        }

        // 3. Kelas & Wali Kelas
        $kelasVII = Kelas::query()->where('nama', 'VII')->firstOrFail();
        $kelasVIII = Kelas::query()->where('nama', 'VIII')->firstOrFail();
        $kelasIX = Kelas::query()->where('nama', 'IX')->firstOrFail();

        $kelasVII->update(['wali_kelas_id' => $gtks['guru@demo.aksara.id']->id, 'wali_kelas' => $gtks['guru@demo.aksara.id']->nama]);
        $kelasVIII->update(['wali_kelas_id' => $gtks['kesiswaan@demo.aksara.id']->id, 'wali_kelas' => $gtks['kesiswaan@demo.aksara.id']->nama]);
        $kelasIX->update(['wali_kelas_id' => $gtks['akreditasi@demo.aksara.id']->id, 'wali_kelas' => $gtks['akreditasi@demo.aksara.id']->nama]);

        // 4. Siswa Fiktif (36 siswa — 12 per kelas, termasuk 1 akun contoh portal siswa)
        $daftarKelas = [$kelasVII, $kelasVIII, $kelasIX];
        $semuaSiswa = collect();
        $nomorUrut = 1;

        foreach ($daftarKelas as $idxKelas => $kelas) {
            for ($i = 1; $i <= 12; $i++) {
                $isSamplePortal = ($idxKelas === 0 && $i === 1);
                $jk = ($i % 2 === 1) ? JenisKelamin::LakiLaki : JenisKelamin::Perempuan;
                $nis = '26'.str_pad((string) $nomorUrut, 4, '0', STR_PAD_LEFT);

                $siswa = Siswa::query()->firstOrCreate(
                    ['nis' => $nis],
                    [
                        'nisn' => $isSamplePortal ? '0013051701' : $faker->unique()->numerify('00########'),
                        'nama_lengkap' => $isSamplePortal ? 'Ahmad Fauzi' : $faker->name($jk === JenisKelamin::LakiLaki ? 'male' : 'female'),
                        'jenis_kelamin' => $jk,
                        'tempat_lahir' => $faker->city(),
                        'tanggal_lahir' => $isSamplePortal ? '2013-05-17' : $faker->dateTimeBetween('-15 years', '-12 years')->format('Y-m-d'),
                        'agama' => Agama::Islam,
                        'alamat' => $faker->address(),
                        'kelas_id' => $kelas->id,
                        'status' => StatusSiswa::Aktif,
                        'tanggal_diterima' => now()->subMonths(5)->toDateString(),
                    ],
                );

                RiwayatKelas::query()->firstOrCreate(
                    ['siswa_id' => $siswa->id, 'tahun_ajaran_id' => $tahun->id],
                    ['kelas_id' => $kelas->id],
                );

                $semuaSiswa->push($siswa);
                $nomorUrut++;
            }
        }

        // 5. Pembagian Mengajar & Jadwal Terbit
        $mapelNames = ['Matematika', 'Bahasa Indonesia', 'Ilmu Pengetahuan Alam', 'Bahasa Inggris', 'Fiqih', 'Al-Qur\'an Hadist'];
        $mapels = MataPelajaran::query()->whereIn('nama', $mapelNames)->get()->keyBy('nama');
        $guruList = [
            $gtks['guru@demo.aksara.id'],
            $gtks['kurikulum@demo.aksara.id'],
            $gtks['kesiswaan@demo.aksara.id'],
            $gtks['akreditasi@demo.aksara.id'],
            $gtks['laila@demo.aksara.id'],
        ];

        $jadwal = Jadwal::query()->firstOrCreate(
            ['tahun_ajaran_id' => $tahun->id, 'semester' => $semester],
            ['nama' => 'Jadwal Demo Reguler'],
        );

        $hariList = [Hari::Senin, Hari::Selasa, Hari::Rabu, Hari::Kamis, Hari::Jumat, Hari::Sabtu];
        foreach ($daftarKelas as $kIdx => $kelas) {
            foreach ($mapelNames as $mIdx => $namaMapel) {
                $mp = $mapels->get($namaMapel);
                if (! $mp instanceof MataPelajaran) {
                    continue;
                }
                $guru = $guruList[($mIdx + $kIdx) % count($guruList)];
                $tugas = PembagianMengajar::query()->firstOrCreate(
                    ['tahun_ajaran_id' => $tahun->id, 'kelas_id' => $kelas->id, 'mata_pelajaran_id' => $mp->id],
                    ['gtk_id' => $guru->id, 'jp_per_minggu' => 2],
                );

                $hari = $hariList[$mIdx % count($hariList)];
                $jpMulai = 1 + ($kIdx * 2);
                foreach ([$jpMulai, $jpMulai + 1] as $jpKe) {
                    IsiJadwal::query()->firstOrCreate(
                        ['jadwal_id' => $jadwal->id, 'kelas_id' => $kelas->id, 'hari' => $hari, 'jp_ke' => $jpKe],
                        ['pembagian_mengajar_id' => $tugas->id],
                    );
                }
            }
        }
        $jadwal->terbitkan();

        // 6. Nilai Sumatif, SAS, dan Nilai Akhir (untuk kelas VII Matematika & IPA)
        $kalkulator = app(KalkulatorNilaiMerdeka::class);
        $siswaVII = $semuaSiswa->where('kelas_id', $kelasVII->id)->values();
        foreach (['Matematika', 'Ilmu Pengetahuan Alam'] as $namaMapel) {
            $mp = $mapels->get($namaMapel);
            if (! $mp instanceof MataPelajaran) {
                continue;
            }
            $s1 = PenilaianMapel::query()->firstOrCreate(
                ['tahun_ajaran_id' => $tahun->id, 'semester' => $semester, 'kelas_id' => $kelasVII->id, 'mata_pelajaran_id' => $mp->id, 'jenis' => JenisPenilaian::Sumatif, 'nomor' => 1],
                ['materi' => 'Bab 1 Konsep Dasar', 'kktp' => 75],
            );
            $s2 = PenilaianMapel::query()->firstOrCreate(
                ['tahun_ajaran_id' => $tahun->id, 'semester' => $semester, 'kelas_id' => $kelasVII->id, 'mata_pelajaran_id' => $mp->id, 'jenis' => JenisPenilaian::Sumatif, 'nomor' => 2],
                ['materi' => 'Bab 2 Penerapan', 'kktp' => 75],
            );
            $sas = PenilaianMapel::query()->firstOrCreate(
                ['tahun_ajaran_id' => $tahun->id, 'semester' => $semester, 'kelas_id' => $kelasVII->id, 'mata_pelajaran_id' => $mp->id, 'jenis' => JenisPenilaian::Sas, 'nomor' => 1],
                ['materi' => 'Asesmen Akhir Semester'],
            );

            foreach ($siswaVII as $s) {
                DetailNilaiSiswa::query()->firstOrCreate(['penilaian_mapel_id' => $s1->id, 'siswa_id' => $s->id], ['nilai' => $faker->numberBetween(76, 95)]);
                DetailNilaiSiswa::query()->firstOrCreate(['penilaian_mapel_id' => $s2->id, 'siswa_id' => $s->id], ['nilai' => $faker->numberBetween(75, 96)]);
                DetailNilaiSiswa::query()->firstOrCreate(['penilaian_mapel_id' => $sas->id, 'siswa_id' => $s->id], ['nilai' => $faker->numberBetween(74, 94)]);
            }

            $kalkulator->sinkronkanNilaiAkhir($tahun->id, $semester, $kelasVII->id, $mp->id, $siswaVII->pluck('id')->all(), 75);
        }

        // 7. Presensi, Keuangan, Kesiswaan, Ekskul, Surat, Pengumuman
        $siswaSample = $siswaVII->first();
        if ($siswaSample instanceof Siswa) {
            foreach (range(1, 5) as $hariLalu) {
                PresensiSiswa::query()->firstOrCreate(
                    ['siswa_id' => $siswaSample->id, 'tanggal' => now('Asia/Jakarta')->subDays($hariLalu)->toDateString()],
                    [
                        'kelas_id' => $kelasVII->id,
                        'tahun_ajaran_id' => $tahun->id,
                        'semester' => $semester->value,
                        'status' => $hariLalu === 3 ? 'sakit' : 'hadir',
                        'terlambat_menit' => 0,
                        'pencatat_id' => $admin->id,
                    ],
                );
            }

            $tagihan = TagihanSiswa::query()->firstOrCreate(
                ['siswa_id' => $siswaSample->id, 'periode' => now()->format('Y-m'), 'nama' => 'Infaq Bulanan'],
                ['tahun_ajaran_id' => $tahun->id, 'pencatat_id' => $admin->id, 'nominal' => 100000, 'jatuh_tempo' => now()->endOfMonth()->toDateString()],
            );

            TransaksiKeuangan::query()->firstOrCreate(
                ['tagihan_siswa_id' => $tagihan->id, 'uraian' => 'Cicilan Infaq Bulanan'],
                ['nomor' => 'KM-DEMO-001', 'metode' => 'tunai', 'pencatat_id' => $admin->id, 'tanggal' => now()->toDateString(), 'jenis' => 'pemasukan', 'kategori' => 'Infaq Siswa', 'nominal' => 50000],
            );

            TabunganSiswa::query()->firstOrCreate(
                ['siswa_id' => $siswaSample->id, 'keterangan' => 'Setoran awal tabungan demo'],
                ['pencatat_id' => $admin->id, 'tanggal' => now()->subDays(2)->toDateString(), 'jenis' => 'setor', 'nominal' => 150000],
            );

            PrestasiSiswa::query()->firstOrCreate(
                ['siswa_id' => $siswaSample->id, 'nama_prestasi' => 'Juara 1 KSM Matematika Tingkat Kabupaten'],
                ['tahun_ajaran_id' => $tahun->id, 'pencatat_id' => $admin->id, 'tanggal' => now()->subWeeks(2)->toDateString(), 'tingkat' => 'Kabupaten', 'peringkat' => 'Juara 1'],
            );

            PelanggaranSiswa::query()->firstOrCreate(
                ['siswa_id' => $siswaSample->id, 'pelanggaran' => 'Terlambat mengikuti apel pagi'],
                ['tahun_ajaran_id' => $tahun->id, 'pencatat_id' => $admin->id, 'tanggal' => now()->subDays(4)->toDateString(), 'kategori' => 'Kedisiplinan', 'poin' => 5, 'status' => 'dibina'],
            );

            $pramuka = Ekstrakurikuler::query()->where('nama', 'like', '%Pramuka%')->first();
            if ($pramuka instanceof Ekstrakurikuler) {
                AnggotaOrganisasi::query()->firstOrCreate(
                    ['ekstrakurikuler_id' => $pramuka->id, 'tahun_ajaran_id' => $tahun->id, 'siswa_id' => $siswaSample->id],
                    ['jabatan' => 'Pengurus Inti'],
                );
            }
        }

        SuratMasuk::query()->firstOrCreate(
            ['nomor_surat' => 'B-102/Kk.10.05/PP.00/2026'],
            [
                'tanggal_diterima' => now()->subDays(3)->toDateString(),
                'tanggal_surat' => now()->subDays(5)->toDateString(),
                'pengirim' => 'Kantor Kementerian Agama Kabupaten',
                'perihal' => 'Edaran Pelaksanaan Asesmen Madrasah',
                'sifat' => SifatSurat::Penting,
                'status' => StatusSuratMasuk::Baru,
            ],
        );

        Pengumuman::query()->firstOrCreate(
            ['judul' => 'Selamat Datang di Aksara Demo'],
            [
                'isi' => 'Ini adalah lingkungan demo Aksara dengan data contoh. Seluruh data akan direset otomatis setiap pukul 03:00 WIB.',
                'tujuan' => 'semua',
                'is_aktif' => true,
            ],
        );
    }
}
