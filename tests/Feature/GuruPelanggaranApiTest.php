<?php

use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\PelanggaranSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('allows any active guru to report and view student violation history and delete own pending report', function () {
    $tahun = TahunAjaran::factory()->aktif()->create();
    $kelas = Kelas::factory()->create(['nama' => 'VII.A']);
    $siswa = Siswa::factory()->create(['kelas_id' => $kelas->id]);

    $user1 = User::factory()->create(['name' => 'Guru Satu']);
    Gtk::factory()->create(['user_id' => $user1->id, 'is_aktif' => true]);

    $user2 = User::factory()->create(['name' => 'Guru Dua']);
    Gtk::factory()->create(['user_id' => $user2->id, 'is_aktif' => true]);

    Sanctum::actingAs($user1);

    $created = $this->postJson('/api/v1/guru/pelanggaran', [
        'siswa_id' => $siswa->id,
        'kategori' => 'ringan',
        'pelanggaran' => 'Tidak membawa buku paket saat KBM',
        'tindak_lanjut' => 'Ditegur di kelas',
    ])->assertCreated()->json();

    // Guru 2 dapat melihat riwayat pelanggaran yang dicatat Guru 1
    Sanctum::actingAs($user2);
    $res = $this->getJson('/api/v1/guru/pelanggaran')->assertOk()->json();

    expect($res['riwayat'])->toHaveCount(1)
        ->and($res['riwayat'][0]['pelanggaran'])->toBe('Tidak membawa buku paket saat KBM')
        ->and($res['riwayat'][0]['poin'])->toBe(5)
        ->and($res['riwayat'][0]['pencatat'])->toBe('Guru Satu')
        ->and($res['riwayat'][0]['milik_sendiri'])->toBeFalse();

    // Guru 2 tidak bisa menghapus laporan milik Guru 1
    $this->deleteJson("/api/v1/guru/pelanggaran/{$created['id']}")->assertForbidden();

    // Guru 1 bisa menghapus laporannya sendiri selama status masih proses
    Sanctum::actingAs($user1);
    $this->deleteJson("/api/v1/guru/pelanggaran/{$created['id']}")->assertOk();

    expect(PelanggaranSiswa::query()->count())->toBe(0);
});
