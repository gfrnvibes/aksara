<?php

use App\Enums\Hari;
use App\Enums\JenisAgenda;
use App\Models\Gtk;
use App\Models\JadwalPiketMingguan;
use App\Models\KalenderAkademik;
use App\Models\PenugasanPiket;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Harian\AksesHarian;
use App\Services\Harian\GeneratorPenugasanPiket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('generator penugasan piket melewati hari minggu dan hari libur kalender akademik', function () {
    $user = User::factory()->create();
    $gtkSenin = Gtk::factory()->create([
        'nama' => 'Ustadz Ahmad',
        'is_aktif' => true,
    ]);
    $gtkSenin->forceFill(['user_id' => $user->id])->save();
    $tahun = TahunAjaran::query()->create([
        'nama' => '2026/2027',
        'is_aktif' => true,
    ]);

    JadwalPiketMingguan::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'semester' => null,
        'hari' => Hari::Senin->value,
        'gtk_id' => $gtkSenin->id,
        'aktif' => true,
    ]);

    // 2026-11-30 adalah Senin, kita jadikan hari libur
    KalenderAkademik::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'nama' => 'Libur Khusus',
        'jenis' => JenisAgenda::Libur,
        'tanggal_mulai' => '2026-11-30',
        'tanggal_selesai' => '2026-11-30',
    ]);

    // Rentang: Minggu 2026-11-29 s.d. Senin 2026-12-07 (ada 2 Senin: 30 Nov libur, 7 Des efektif)
    $hasil = app(GeneratorPenugasanPiket::class)->generate(
        $tahun,
        null,
        Carbon::parse('2026-11-29', 'Asia/Jakarta'),
        Carbon::parse('2026-12-07', 'Asia/Jakarta'),
        $user->id,
        [1, 2, 3, 4, 5, 6],
    );

    expect($hasil['penugasan_dibuat'])->toBe(1);
    expect(PenugasanPiket::query()->whereDate('tanggal', '2026-11-30')->exists())->toBeFalse();
    expect(PenugasanPiket::query()->whereDate('tanggal', '2026-12-07')->where('gtk_id', $gtkSenin->id)->exists())->toBeTrue();
    expect(AksesHarian::piket($user, '2026-12-07'))->toBeTrue();
});

test('generator menjaga riwayat masa lalu tetap utuh saat jadwal mendatang diperbarui', function () {
    $userLama = User::factory()->create();
    $userBaru = User::factory()->create();
    $gtkLama = Gtk::factory()->create([
        'nama' => 'Guru Lama',
        'is_aktif' => true,
    ]);
    $gtkLama->forceFill(['user_id' => $userLama->id])->save();
    $gtkBaru = Gtk::factory()->create([
        'nama' => 'Guru Baru',
        'is_aktif' => true,
    ]);
    $gtkBaru->forceFill(['user_id' => $userBaru->id])->save();
    $tahun = TahunAjaran::query()->create([
        'nama' => '2026/2027',
        'is_aktif' => true,
    ]);

    $kemarin = Carbon::parse(AksesHarian::hariIni(), 'Asia/Jakarta')->subDay();
    $besok = Carbon::parse(AksesHarian::hariIni(), 'Asia/Jakarta')->addDay();
    if (Hari::dariTanggal($besok) === null) {
        $besok = $besok->addDay();
    }
    $hariBesok = Hari::dariTanggal($besok);

    PenugasanPiket::query()->create([
        'tanggal' => $kemarin->toDateString(),
        'gtk_id' => $gtkLama->id,
        'pencatat_id' => $userLama->id,
    ]);
    PenugasanPiket::query()->create([
        'tanggal' => $besok->toDateString(),
        'gtk_id' => $gtkLama->id,
        'pencatat_id' => $userLama->id,
    ]);

    JadwalPiketMingguan::query()->create([
        'tahun_ajaran_id' => $tahun->id,
        'semester' => null,
        'hari' => $hariBesok->value,
        'gtk_id' => $gtkBaru->id,
        'aktif' => true,
    ]);

    app(GeneratorPenugasanPiket::class)->generate(
        $tahun,
        null,
        $kemarin,
        $besok,
        $userBaru->id,
        [1, 2, 3, 4, 5, 6],
        true,
    );

    expect(PenugasanPiket::query()->whereDate('tanggal', $kemarin->toDateString())->where('gtk_id', $gtkLama->id)->exists())->toBeTrue();
    expect(PenugasanPiket::query()->whereDate('tanggal', $besok->toDateString())->where('gtk_id', $gtkLama->id)->exists())->toBeFalse();
    expect(PenugasanPiket::query()->whereDate('tanggal', $besok->toDateString())->where('gtk_id', $gtkBaru->id)->exists())->toBeTrue();
});
