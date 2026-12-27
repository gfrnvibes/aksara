<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A scheduled exam subject/session slot within an exam activity.
 *
 * @property int $id
 * @property int $kegiatan_ujian_id
 * @property Carbon $tanggal
 * @property string $jam_mulai
 * @property string $jam_selesai
 * @property string $nama_mapel
 * @property int|null $ujian_id
 * @property int|null $tingkat
 * @property bool $is_istirahat
 * @property int $urutan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read KegiatanUjian $kegiatanUjian
 * @property-read Ujian|null $ujian
 * @property-read Collection<int, PengawasSesiUjian> $pengawasSesi
 */
#[Fillable([
    'kegiatan_ujian_id',
    'tanggal',
    'jam_mulai',
    'jam_selesai',
    'nama_mapel',
    'ujian_id',
    'tingkat',
    'is_istirahat',
    'urutan',
])]
class JadwalUjian extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'tingkat' => 'integer',
            'is_istirahat' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<KegiatanUjian, $this>
     */
    public function kegiatanUjian(): BelongsTo
    {
        return $this->belongsTo(KegiatanUjian::class);
    }

    /**
     * @return BelongsTo<Ujian, $this>
     */
    public function ujian(): BelongsTo
    {
        return $this->belongsTo(Ujian::class);
    }

    /**
     * @return HasMany<PengawasSesiUjian, $this>
     */
    public function pengawasSesi(): HasMany
    {
        return $this->hasMany(PengawasSesiUjian::class);
    }

    public function rentangJam(): string
    {
        return "{$this->jam_mulai} – {$this->jam_selesai}";
    }
}
