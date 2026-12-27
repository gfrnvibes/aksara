<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guest/monitoring log entry during an exam period.
 *
 * @property int $id
 * @property int $kegiatan_ujian_id
 * @property Carbon $tanggal
 * @property string $nama_tamu
 * @property string|null $jabatan_instansi
 * @property string $keperluan_catatan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read KegiatanUjian $kegiatanUjian
 */
#[Fillable(['kegiatan_ujian_id', 'tanggal', 'nama_tamu', 'jabatan_instansi', 'keperluan_catatan'])]
class BukuTamuUjian extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    /**
     * @return BelongsTo<KegiatanUjian, $this>
     */
    public function kegiatanUjian(): BelongsTo
    {
        return $this->belongsTo(KegiatanUjian::class);
    }
}
