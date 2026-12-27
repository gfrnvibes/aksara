<?php

use App\Models\BukuPerpustakaan;
use App\Models\Ekstrakurikuler;
use App\Models\MataPelajaran;

use function Pest\Laravel\get;

it('lists only the active subjects from the master data', function () {
    MataPelajaran::factory()->create(['nama' => 'Fikih']);
    MataPelajaran::factory()->create(['nama' => 'Bahasa Sunda', 'is_aktif' => false]);
    Ekstrakurikuler::factory()->create(['nama' => 'Pramuka']);

    get(route('home'))
        ->assertOk()
        ->assertSeeText(['Berilmu dan berakhlak,', 'Fikih', 'Pramuka'])
        ->assertDontSeeText('Bahasa Sunda');
});

it('shows contact details only when the madrasah has filled them in', function () {
    config(['sekolah.telepon' => null, 'sekolah.whatsapp' => null]);

    get(route('home'))
        ->assertOk()
        ->assertDontSeeText('Telepon')
        ->assertDontSee('wa.me/62', escape: false);

    config(['sekolah.telepon' => '(0262) 123456', 'sekolah.whatsapp' => '+62 812-3456-7890']);

    get(route('home'))
        ->assertSeeText('(0262) 123456')
        ->assertSee('https://wa.me/6281234567890', escape: false);
});

it('shows the quick access section to the digital library with active book count', function () {
    BukuPerpustakaan::query()->create(['judul' => 'Buku Aktif 1', 'kategori' => 'pai', 'file_pdf' => 'perpustakaan/1.pdf', 'is_aktif' => true]);
    BukuPerpustakaan::query()->create(['judul' => 'Buku Aktif 2', 'kategori' => 'umum', 'file_pdf' => 'perpustakaan/2.pdf', 'is_aktif' => true]);
    BukuPerpustakaan::query()->create(['judul' => 'Buku Nonaktif', 'kategori' => 'umum', 'file_pdf' => 'perpustakaan/3.pdf', 'is_aktif' => false]);

    get(route('home'))
        ->assertOk()
        ->assertSeeText(['Perpustakaan digital', '2 koleksi buku', 'Buka Perpustakaan'])
        ->assertSee(route('perpustakaan.index'), escape: false);
});
