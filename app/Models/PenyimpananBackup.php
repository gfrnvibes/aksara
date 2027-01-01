<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Konfigurasi tujuan penyimpanan backup eksternal (Cloudflare R2, Google Drive, S3-compatible).
 *
 * @property int $id
 * @property string $nama
 * @property string $kode_disk
 * @property string $driver
 * @property array<string, mixed> $konfigurasi
 * @property bool $is_aktif
 * @property Carbon|null $terakhir_diuji_at
 * @property string|null $status_uji
 * @property string|null $pesan_uji
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'nama',
    'kode_disk',
    'driver',
    'konfigurasi',
    'is_aktif',
    'terakhir_diuji_at',
    'status_uji',
    'pesan_uji',
])]
class PenyimpananBackup extends Model
{
    public const string DRIVER_R2 = 'r2';

    public const string DRIVER_GOOGLE = 'google';

    public const string DRIVER_S3 = 's3';

    /**
     * @return array<string, string>
     */
    public static function opsiDriver(): array
    {
        return [
            self::DRIVER_R2 => 'Cloudflare R2',
            self::DRIVER_GOOGLE => 'Google Drive',
            self::DRIVER_S3 => 'S3-Compatible (AWS S3 / B2 / MinIO / Wasabi)',
        ];
    }

    protected function casts(): array
    {
        return [
            'konfigurasi' => 'encrypted:array',
            'is_aktif' => 'boolean',
            'terakhir_diuji_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PenyimpananBackup $model): void {
            if (blank($model->kode_disk)) {
                $base = 'ext_'.Str::slug($model->nama, '_');
                $base = Str::limit($base, 48, '');
                $kode = $base;
                $i = 2;
                while (static::query()->where('kode_disk', $kode)->exists()) {
                    $kode = $base.'_'.$i;
                    $i++;
                }
                $model->kode_disk = $kode;
            }
        });
    }

    public function labelDriver(): string
    {
        return self::opsiDriver()[$this->driver] ?? strtoupper($this->driver);
    }

    public function ringkasanTujuan(): string
    {
        $cfg = $this->konfigurasi;

        return match ($this->driver) {
            self::DRIVER_GOOGLE => 'Folder: '.(string) ($cfg['folder'] ?? 'Backup Aksara'),
            self::DRIVER_R2, self::DRIVER_S3 => 'Bucket: '.(string) ($cfg['bucket'] ?? '-'),
            default => $this->kode_disk,
        };
    }

    /**
     * Konversi konfigurasi tersimpan menjadi array konfigurasi disk Laravel Filesystem.
     *
     * @return array<string, mixed>
     */
    public function keKonfigurasiDisk(): array
    {
        $cfg = $this->konfigurasi;

        if ($this->driver === self::DRIVER_GOOGLE) {
            return [
                'driver' => 'google',
                'clientId' => (string) ($cfg['client_id'] ?? ''),
                'clientSecret' => (string) ($cfg['client_secret'] ?? ''),
                'refreshToken' => (string) ($cfg['refresh_token'] ?? ''),
                'folder' => filled($cfg['folder'] ?? null) ? (string) $cfg['folder'] : 'Backup Aksara',
                'throw' => true,
                'report' => false,
            ];
        }

        if ($this->driver === self::DRIVER_R2) {
            return [
                'driver' => 's3',
                'key' => (string) ($cfg['access_key_id'] ?? ''),
                'secret' => (string) ($cfg['secret_access_key'] ?? ''),
                'region' => 'auto',
                'bucket' => (string) ($cfg['bucket'] ?? ''),
                'endpoint' => (string) ($cfg['endpoint'] ?? ''),
                'use_path_style_endpoint' => true,
                'visibility' => 'private',
                'throw' => true,
                'report' => false,
            ];
        }

        return [
            'driver' => 's3',
            'key' => (string) ($cfg['access_key_id'] ?? ''),
            'secret' => (string) ($cfg['secret_access_key'] ?? ''),
            'region' => filled($cfg['region'] ?? null) ? (string) $cfg['region'] : 'us-east-1',
            'bucket' => (string) ($cfg['bucket'] ?? ''),
            'endpoint' => filled($cfg['endpoint'] ?? null) ? (string) $cfg['endpoint'] : null,
            'use_path_style_endpoint' => (bool) ($cfg['use_path_style_endpoint'] ?? false),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ];
    }
}
