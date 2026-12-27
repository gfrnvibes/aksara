<?php

namespace App\Models;

use App\Enums\JenisPenilaian;
use App\Enums\Semester;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property int $kelas_id
 * @property int $mata_pelajaran_id
 * @property JenisPenilaian $jenis
 * @property int $nomor
 * @property string|null $materi
 * @property int|null $kktp
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tahun_ajaran_id',
    'semester',
    'kelas_id',
    'mata_pelajaran_id',
    'jenis',
    'nomor',
    'materi',
    'kktp',
])]
class PenilaianMapel extends Model
{
    public const MAX_SUMATIF = 15;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'jenis' => JenisPenilaian::class,
            'nomor' => 'integer',
            'kktp' => 'integer',
        ];
    }

    public function labelKode(): string
    {
        return "{$this->jenis->prefixSheet()} {$this->nomor}";
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /** @return BelongsTo<MataPelajaran, $this> */
    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class);
    }

    /** @return HasMany<DetailNilaiSiswa, $this> */
    public function detailNilai(): HasMany
    {
        return $this->hasMany(DetailNilaiSiswa::class);
    }
}
