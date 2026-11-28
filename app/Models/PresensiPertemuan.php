<?php

namespace App\Models;

use App\Models\Concerns\TanggalHarian;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $jurnal_mengajar_id
 * @property int $tahun_ajaran_id
 * @property int $kelas_id
 * @property int $mata_pelajaran_id
 * @property int $siswa_id
 * @property Carbon $tanggal
 * @property string $status
 * @property string|null $catatan
 */
#[Guarded(['id'])]
class PresensiPertemuan extends Model
{
    use TanggalHarian;

    /** @var array<string, string> */
    public const array STATUS = [
        'hadir' => 'Hadir',
        'terlambat' => 'Terlambat',
        'pulang_awal' => 'Pulang Awal',
        'sakit' => 'Sakit',
        'izin' => 'Izin',
        'alpa' => 'Alpa / Bolos',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    /** @return BelongsTo<JurnalMengajar, $this> */
    public function jurnalMengajar(): BelongsTo
    {
        return $this->belongsTo(JurnalMengajar::class);
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class)->withTrashed();
    }
}
