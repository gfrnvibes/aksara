<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $penilaian_mapel_id
 * @property int $siswa_id
 * @property int|null $nilai
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['penilaian_mapel_id', 'siswa_id', 'nilai'])]
class DetailNilaiSiswa extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nilai' => 'integer',
        ];
    }

    /** @return BelongsTo<PenilaianMapel, $this> */
    public function penilaianMapel(): BelongsTo
    {
        return $this->belongsTo(PenilaianMapel::class);
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }
}
