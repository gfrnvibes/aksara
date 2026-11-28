<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property bool $aktif
 * @property string $nama_lokasi
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int $radius_meter
 * @property string $jam_mulai
 * @property string $jam_selesai
 * @property bool $wajib_foto
 * @property string $mode_presensi_kelas
 * @property string $mode_presensi_ibadah
 * @property string $jam_pulang_mulai
 * @property string $jam_pulang_jumat
 * @property bool $auto_alfa_aktif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'aktif',
    'nama_lokasi',
    'latitude',
    'longitude',
    'radius_meter',
    'jam_mulai',
    'jam_selesai',
    'wajib_foto',
    'mode_presensi_kelas',
    'mode_presensi_ibadah',
    'jam_pulang_mulai',
    'jam_pulang_jumat',
    'auto_alfa_aktif',
])]
class PengaturanPresensi extends Model
{
    public const array MODE_OPSI = [
        'konvensional' => 'Konvensional (Input Guru / Piket)',
        'digital' => 'Digital (RFID / QR / Fingerprint)',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_meter' => 'integer',
            'wajib_foto' => 'boolean',
            'auto_alfa_aktif' => 'boolean',
        ];
    }

    public static function aktif(): self
    {
        return static::query()->firstOrCreate([], [
            'aktif' => true,
            'nama_lokasi' => 'Madrasah',
            'radius_meter' => 100,
            'jam_mulai' => '06:00',
            'jam_selesai' => '08:30',
            'wajib_foto' => true,
            'mode_presensi_kelas' => 'konvensional',
            'mode_presensi_ibadah' => 'konvensional',
            'jam_pulang_mulai' => '13:30',
            'jam_pulang_jumat' => '09:30',
            'auto_alfa_aktif' => false,
        ]);
    }
}
