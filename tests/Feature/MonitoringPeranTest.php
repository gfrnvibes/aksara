<?php

use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('auth me mengembalikan daftar roles dan akses struktural', function () {
    $user = User::factory()->create();
    $gtk = Gtk::factory()->create(['is_aktif' => true]);
    $gtk->forceFill(['user_id' => $user->id])->save();

    Kelas::factory()->create([
        'tingkat' => 7,
        'nama' => 'VII A',
        'wali_kelas_id' => $gtk->id,
        'is_aktif' => true,
    ]);

    Role::findOrCreate('bendahara', 'web');
    $user->assignRole('bendahara');

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.roles.0', 'bendahara')
        ->assertJsonPath('user.akses.wali_kelas', true)
        ->assertJsonPath('user.akses.piket', false);
});

test('endpoint monitoring peran hanya mengizinkan role yang berhak', function () {
    $guruBiasa = User::factory()->create();
    $gtkBiasa = Gtk::factory()->create(['is_aktif' => true]);
    $gtkBiasa->forceFill(['user_id' => $guruBiasa->id])->save();

    Sanctum::actingAs($guruBiasa);
    $this->getJson('/api/v1/monitoring/keuangan')->assertForbidden();
    $this->getJson('/api/v1/monitoring/eksekutif')->assertForbidden();

    $bendahara = User::factory()->create();
    $gtkBendahara = Gtk::factory()->create(['is_aktif' => true]);
    $gtkBendahara->forceFill(['user_id' => $bendahara->id])->save();
    Role::findOrCreate('bendahara', 'web');
    $bendahara->assignRole('bendahara');

    Sanctum::actingAs($bendahara);
    $this->getJson('/api/v1/monitoring/keuangan')->assertOk();
    $this->getJson('/api/v1/monitoring/akreditasi')->assertForbidden();

    $kepala = User::factory()->create();
    $gtkKepala = Gtk::factory()->create(['is_aktif' => true]);
    $gtkKepala->forceFill(['user_id' => $kepala->id])->save();
    Role::findOrCreate('kepala_madrasah', 'web');
    $kepala->assignRole('kepala_madrasah');

    Sanctum::actingAs($kepala);
    $this->getJson('/api/v1/monitoring/eksekutif')->assertOk();
    $this->getJson('/api/v1/monitoring/kurikulum')->assertOk();
    $this->getJson('/api/v1/monitoring/kesiswaan')->assertOk();
    $this->getJson('/api/v1/monitoring/tata-usaha')->assertOk();
    $this->getJson('/api/v1/monitoring/akreditasi')->assertOk();
});
