<?php

namespace App\Models;

use App\Models\Concerns\TanggalHarian;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tahun_ajaran_id
 * @property int $kelas_id
 * @property int $siswa_id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property string $status
 * @property string|null $waktu_tap
 * @property string $metode
 * @property string|null $catatan
 * @property int|null $pencatat_id
 * @property-read Siswa $siswa
 * @property-read Kelas $kelas
 */
#[Guarded(['id'])]
class PresensiIbadahSiswa extends Model
{
    use TanggalHarian;

    public const array STATUS = [
        'hadir' => 'Hadir',
        'halangan' => 'Halangan',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'alpa' => 'Alpa',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class)->withTrashed();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }
}
