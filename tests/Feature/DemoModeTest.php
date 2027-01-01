<?php

use App\Filament\Pages\BackupData;
use App\Models\Gtk;
use App\Models\Jadwal;
use App\Models\NilaiRapor;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Config;

it('refuses to run aksara:reset-demo when APP_DEMO is false', function (): void {
    Config::set('app.demo', false);

    $this->artisan('aksara:reset-demo', ['--force' => true])
        ->expectsOutputToContain('APP_DEMO tidak aktif')
        ->assertExitCode(1);
});

it('seeds realistic demo data cleanly with DemoSeeder and disables restore in demo mode', function (): void {
    $this->seed(DemoSeeder::class);

    expect(User::query()->where('email', 'admin@demo.aksara.id')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'guru@demo.aksara.id')->exists())->toBeTrue()
        ->and(Gtk::query()->count())->toBeGreaterThanOrEqual(8)
        ->and(Siswa::query()->count())->toBe(36)
        ->and(Siswa::query()->where('nis', '260001')->exists())->toBeTrue()
        ->and(Jadwal::query()->count())->toBeGreaterThanOrEqual(1)
        ->and(NilaiRapor::query()->count())->toBeGreaterThan(0);

    Config::set('app.demo', true);
    expect(BackupData::canRestore())->toBeFalse();
});
