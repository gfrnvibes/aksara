<?php

use App\Filament\Pages\BackupData;
use App\Models\PenyimpananBackup;
use App\Services\PenyimpananBackupManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

it('excludes perpustakaan directory from backup files', function (): void {
    $excludes = config('backup.backup.source.files.exclude');

    expect($excludes)->toContain(storage_path('app/private/perpustakaan'));
});

it('encrypts credentials and registers active external backup destinations at runtime', function (): void {
    $r2 = PenyimpananBackup::query()->create([
        'nama' => 'Cloudflare R2 Sekolah',
        'driver' => PenyimpananBackup::DRIVER_R2,
        'konfigurasi' => [
            'access_key_id' => 'AKIA-TEST-123',
            'secret_access_key' => 'SUPER-SECRET-R2',
            'bucket' => 'aksara-prod',
            'endpoint' => 'https://example.r2.cloudflarestorage.com',
        ],
        'is_aktif' => true,
    ]);

    $nonaktif = PenyimpananBackup::query()->create([
        'nama' => 'Google Drive Cadangan',
        'driver' => PenyimpananBackup::DRIVER_GOOGLE,
        'konfigurasi' => [
            'client_id' => 'cid-1',
            'client_secret' => 'csec-1',
            'refresh_token' => 'rtok-1',
            'folder' => 'Backup Aksara',
        ],
        'is_aktif' => false,
    ]);

    // Kredensial tersimpan terenkripsi di database (tidak plaintext)
    $raw = (string) DB::table('penyimpanan_backups')->where('id', $r2->id)->value('konfigurasi');
    expect($raw)->not->toContain('SUPER-SECRET-R2');

    Config::set('backup.backup.destination.disks', ['local']);
    PenyimpananBackupManager::resetCache();
    PenyimpananBackupManager::terapkanKeKonfigurasi();

    expect(config('backup.backup.destination.disks'))
        ->toContain('local')
        ->toContain($r2->kode_disk)
        ->not->toContain($nonaktif->kode_disk);

    expect(config("filesystems.disks.{$r2->kode_disk}.driver"))->toBe('s3')
        ->and(config("filesystems.disks.{$r2->kode_disk}.bucket"))->toBe('aksara-prod')
        ->and(config("filesystems.disks.{$r2->kode_disk}.secret"))->toBe('SUPER-SECRET-R2')
        ->and(BackupData::labelDisk($r2->kode_disk))->toBe('Cloudflare R2 Sekolah');
});
