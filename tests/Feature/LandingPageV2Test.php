<?php

use App\Enums\Kurikulum;
use App\Models\Ekstrakurikuler;
use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PembagianMengajar;
use App\Models\PengaturanWebsite;
use App\Models\StrukturOrganigram;
use App\Models\TahunAjaran;
use App\Models\User;
use Spatie\Permission\Models\Role;

it('renders the optional modern landing page at /profil-v2 with organigram, visi misi, and guru mapel', function () {
    $tahun = TahunAjaran::factory()->aktif()->create([
        'kurikulum' => Kurikulum::MerdekaKbc,
        'kepala_madrasah' => 'Drs. Ahmad Kepala',
    ]);

    $roleWaka = Role::findOrCreate('wk_kurikulum');
    $userWaka = User::factory()->create();
    $userWaka->assignRole($roleWaka);

    $guru = Gtk::factory()->create([
        'user_id' => $userWaka->id,
        'nama' => 'Siti Guru Mapel, S.Pd.',
        'is_aktif' => true,
        'is_sertifikasi' => true,
    ]);

    $kelas = Kelas::factory()->create(['nama' => 'VII.A', 'wali_kelas_id' => $guru->id]);
    $mapel = MataPelajaran::factory()->create(['nama' => 'Matematika']);
    PembagianMengajar::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'kelas_id' => $kelas->id,
        'mata_pelajaran_id' => $mapel->id,
        'gtk_id' => $guru->id,
    ]);

    Ekstrakurikuler::query()->create([
        'nama' => 'Pramuka',
        'is_wajib' => true,
        'is_aktif' => true,
        'pembina_id' => $guru->id,
    ]);

    PengaturanWebsite::query()->create([
        'nama' => 'MTs Uji Coba',
        'tentang' => 'Tentang madrasah dari admin.',
        'visi' => 'Visi unggul dari panel admin.',
        'misi' => [['judul' => 'Misi Admin', 'isi' => 'Uraian misi dari admin.']],
        'whatsapp' => '628123456789',
        'tiktok' => 'https://tiktok.com/@madrasah',
        'instagram' => 'https://instagram.com/madrasah',
        'facebook' => 'https://facebook.com/madrasah',
        'youtube' => 'https://youtube.com/@madrasah',
    ]);

    StrukturOrganigram::query()->create([
        'tingkat' => 1,
        'jabatan' => 'Kepala Madrasah',
        'nama_manual' => 'Drs. Ahmad Kepala',
        'urutan' => 1,
        'is_aktif' => true,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Visi &amp; Misi Madrasah', false)
        ->assertSee('Visi unggul dari panel admin.')
        ->assertSee('Misi Admin')
        ->assertSee('Struktur Organigram Madrasah')
        ->assertSee('Drs. Ahmad Kepala')
        ->assertSee('Siti Guru Mapel, S.Pd.')
        ->assertSee('Pramuka')
        ->assertSee('https://tiktok.com/@madrasah')
        ->assertSee('https://instagram.com/madrasah')
        ->assertSee('https://facebook.com/madrasah')
        ->assertSee('https://youtube.com/@madrasah')
        ->assertDontSee('#kualitas');
});
