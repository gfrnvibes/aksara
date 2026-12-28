<?php

use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PembagianMengajar;
use App\Models\TahunAjaran;
use Database\Seeders\GuruAtTaufiqSeeder;
use Database\Seeders\MasterDataSeeder;

beforeEach(function () {
    $this->seed(MasterDataSeeder::class);
});

it('seeds the teachers of the timetable with their subjects as this year\'s teaching assignments', function () {
    $gufron = Gtk::factory()->create(['nama' => 'Gufron Nurjalil, S. Kom.']);

    $this->seed(GuruAtTaufiqSeeder::class);
    $this->seed(GuruAtTaufiqSeeder::class);

    $tahunAjaran = TahunAjaran::query()->where('is_aktif', true)->sole();
    $pembagian = PembagianMengajar::query()->where('tahun_ajaran_id', $tahunAjaran->id)->get();

    expect(Gtk::query()->count())->toBe(14)
        ->and(MataPelajaran::query()->whereIn('nama', ['Informatika', 'Tahfidz', 'Bahasa Sunda'])->count())->toBe(3)
        ->and($pembagian->sum('jp_per_minggu'))->toBe(143)
        ->and($pembagian->where('gtk_id', $gufron->id)->sum('jp_per_minggu'))->toBe(17)
        ->and($gufron->refresh()->nama)->toBe('Gufron Nurjalil, S. Kom.')
        ->and($gufron->nomor_kode)->toBe(13)
        ->and(Gtk::query()->where('nama', 'like', 'Sofwan%')->value('nomor_kode'))->toBe(1);

    foreach (['VII' => 48, 'VIII' => 47, 'IX' => 48] as $kelas => $jp) {
        expect($pembagian->where('kelas_id', Kelas::query()->where('nama', $kelas)->value('id'))->sum('jp_per_minggu'))->toBe($jp);
    }
});

it('mencocokkan guru yang sudah diimpor dari EMIS tanpa membuat GTK duplikat', function () {
    $emisNames = [
        'SOFWAN MUNAWAR S.PD.I',
        'ENUR HASANUKRI S.PD.I',
        'DODI RAHMAN S.Pd.I',
        'AHMAD WAHIDIN S.PD',
        'IRMA NURMALASARI S.PD',
        'ABDUL WAHAB S.PD',
        'EVI ALFIKIN S.Pd,',
        'AKOH BAROKAH',
        'MU\'MIN MUSTAWAN JAMIL',
        'AHMAD NUR HALIM',
        'ADE HASAN MUSTOFA',
        'GUPRON NURJALIL',
        'ASEP LUQMANUL HAKIM',
    ];

    foreach ($emisNames as $nama) {
        Gtk::factory()->create(['nama' => $nama]);
    }

    $this->seed(GuruAtTaufiqSeeder::class);

    // 13 guru EMIS terpakai ulang + 1 (Dede Siti Wahidah) yang tidak ada di daftar EMIS tersebut = 14
    expect(Gtk::query()->count())->toBe(14)
        ->and(Gtk::query()->where('nama', 'GUPRON NURJALIL')->value('nomor_kode'))->toBe(13)
        ->and(Gtk::query()->where('nama', 'SOFWAN MUNAWAR S.PD.I')->value('nomor_kode'))->toBe(1)
        ->and(PembagianMengajar::query()->sum('jp_per_minggu'))->toBe(143);
});
