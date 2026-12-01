<?php

use App\Enums\JenisAgenda;
use App\Filament\Resources\KalenderAkademiks\Pages\ManageKalenderAkademiks;
use App\Models\KalenderAkademik;
use App\Models\TahunAjaran;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('can create and update agenda from calendar view on ManageKalenderAkademiks', function () {
    $tahunAjaran = TahunAjaran::factory()->create(['is_aktif' => true]);
    $admin = User::factory()->create()->assignRole(config('filament-shield.super_admin.name'));
    actingAs($admin);

    Livewire::test(ManageKalenderAkademiks::class)
        ->callAction('create', [
            'tahun_ajaran_id' => $tahunAjaran->id,
            'nama' => 'Ujian Akhir Semester',
            'jenis' => JenisAgenda::Ujian->value,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(2)->toDateString(),
            'keterangan' => 'Ujian semester ganjil',
        ])
        ->assertHasNoActionErrors()
        ->callAction('buatPadaTanggal', [
            'tahun_ajaran_id' => $tahunAjaran->id,
            'nama' => 'Rapat Dewan Guru',
            'jenis' => JenisAgenda::Rapat->value,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->toDateString(),
            'keterangan' => null,
        ], ['tanggal' => now()->toDateString()])
        ->assertHasNoActionErrors()
        ->assertSee('Ujian Akhir Semester')
        ->assertSee('Rapat Dewan Guru');

    expect(KalenderAkademik::query()->count())->toBe(2);
});
