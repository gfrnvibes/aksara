<?php

namespace App\Services;

use App\Models\PenyimpananBackup;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PenyimpananBackupManager
{
    /** @var array<string, string>|null */
    protected static ?array $labelCache = null;

    /**
     * Daftarkan seluruh penyimpanan eksternal yang aktif ke runtime config filesystems & spatie backup.
     */
    public static function terapkanKeKonfigurasi(): void
    {
        try {
            if (! Schema::hasTable('penyimpanan_backups')) {
                return;
            }

            $semua = PenyimpananBackup::query()->orderBy('id')->get();
        } catch (Throwable) {
            return;
        }

        static::$labelCache = [];
        $diskTujuan = Config::get('backup.backup.destination.disks', ['local']);
        $diskTujuan = is_array($diskTujuan) ? array_values($diskTujuan) : ['local'];

        foreach ($semua as $item) {
            static::$labelCache[$item->kode_disk] = $item->nama;
            Config::set("filesystems.disks.{$item->kode_disk}", $item->keKonfigurasiDisk());
            Storage::forgetDisk($item->kode_disk);

            if ($item->is_aktif) {
                if (! in_array($item->kode_disk, $diskTujuan, true)) {
                    $diskTujuan[] = $item->kode_disk;
                }
            } else {
                $diskTujuan = array_values(array_filter(
                    $diskTujuan,
                    fn (string $d): bool => $d !== $item->kode_disk,
                ));
            }
        }

        Config::set('backup.backup.destination.disks', $diskTujuan);

        $monitors = Config::get('backup.monitor_backups', []);
        if (is_array($monitors) && isset($monitors[0]) && is_array($monitors[0])) {
            $monitors[0]['disks'] = $diskTujuan;
            Config::set('backup.monitor_backups', $monitors);
        }
    }

    public static function resetCache(): void
    {
        static::$labelCache = null;
    }

    public static function labelUntuk(string $kodeDisk): ?string
    {
        if (static::$labelCache !== null && isset(static::$labelCache[$kodeDisk])) {
            return static::$labelCache[$kodeDisk];
        }

        try {
            if (! Schema::hasTable('penyimpanan_backups')) {
                return null;
            }

            $nama = PenyimpananBackup::query()->where('kode_disk', $kodeDisk)->value('nama');

            return is_string($nama) ? $nama : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Uji konektivitas ke tujuan penyimpanan eksternal dan simpan statusnya.
     *
     * @return array{ok: bool, pesan: string}
     */
    public static function ujiKoneksi(PenyimpananBackup $penyimpanan): array
    {
        Config::set("filesystems.disks.{$penyimpanan->kode_disk}", $penyimpanan->keKonfigurasiDisk());
        Storage::forgetDisk($penyimpanan->kode_disk);

        try {
            Storage::disk($penyimpanan->kode_disk)->directories();

            $penyimpanan->update([
                'terakhir_diuji_at' => now(),
                'status_uji' => 'berhasil',
                'pesan_uji' => 'Koneksi berhasil dan penyimpanan siap menerima backup.',
            ]);

            return ['ok' => true, 'pesan' => 'Koneksi berhasil dan penyimpanan siap menerima backup.'];
        } catch (Throwable $e) {
            $pesan = app(BackupSekolah::class)->pesanKesalahan($e->getMessage());

            $penyimpanan->update([
                'terakhir_diuji_at' => now(),
                'status_uji' => 'gagal',
                'pesan_uji' => $pesan,
            ]);

            return ['ok' => false, 'pesan' => $pesan];
        }
    }

    /**
     * Cek apakah ada konfigurasi R2 atau Google Drive di .env yang belum masuk ke tabel penyimpanan_backups.
     */
    public static function adaKonfigurasiEnvBelumDiimpor(): bool
    {
        try {
            if (! Schema::hasTable('penyimpanan_backups')) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        $r2Ada = filled(config('filesystems.disks.r2.key'))
            && filled(config('filesystems.disks.r2.bucket'))
            && filled(config('filesystems.disks.r2.endpoint'))
            && ! PenyimpananBackup::query()->where('kode_disk', 'r2')->exists();

        $googleAda = (filled(config('filesystems.disks.google.clientId'))
            || filled(config('filesystems.disks.google.refreshToken')))
            && ! PenyimpananBackup::query()->where('kode_disk', 'google')->exists();

        return $r2Ada || $googleAda;
    }

    /**
     * Impor konfigurasi Cloudflare R2 dan Google Drive dari .env ke tabel penyimpanan_backups.
     */
    public static function imporDariEnv(): int
    {
        $jumlah = 0;
        $diskEnv = Config::get('backup.backup.destination.disks', []);
        $diskEnv = is_array($diskEnv) ? $diskEnv : [];

        if (
            filled(config('filesystems.disks.r2.key'))
            && filled(config('filesystems.disks.r2.bucket'))
            && filled(config('filesystems.disks.r2.endpoint'))
            && ! PenyimpananBackup::query()->where('kode_disk', 'r2')->exists()
        ) {
            PenyimpananBackup::query()->create([
                'nama' => 'Cloudflare R2',
                'kode_disk' => 'r2',
                'driver' => PenyimpananBackup::DRIVER_R2,
                'konfigurasi' => [
                    'access_key_id' => (string) config('filesystems.disks.r2.key'),
                    'secret_access_key' => (string) config('filesystems.disks.r2.secret'),
                    'bucket' => (string) config('filesystems.disks.r2.bucket'),
                    'endpoint' => (string) config('filesystems.disks.r2.endpoint'),
                ],
                'is_aktif' => in_array('r2', $diskEnv, true),
            ]);
            $jumlah++;
        }

        if (
            (filled(config('filesystems.disks.google.clientId'))
                || filled(config('filesystems.disks.google.refreshToken')))
            && ! PenyimpananBackup::query()->where('kode_disk', 'google')->exists()
        ) {
            PenyimpananBackup::query()->create([
                'nama' => 'Google Drive',
                'kode_disk' => 'google',
                'driver' => PenyimpananBackup::DRIVER_GOOGLE,
                'konfigurasi' => [
                    'client_id' => (string) config('filesystems.disks.google.clientId'),
                    'client_secret' => (string) config('filesystems.disks.google.clientSecret'),
                    'refresh_token' => (string) config('filesystems.disks.google.refreshToken'),
                    'folder' => (string) (config('filesystems.disks.google.folder') ?: 'Backup Buku Induk'),
                ],
                'is_aktif' => in_array('google', $diskEnv, true),
            ]);
            $jumlah++;
        }

        if ($jumlah > 0) {
            static::terapkanKeKonfigurasi();
        }

        return $jumlah;
    }
}
