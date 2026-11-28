<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A student sitting an exam: the packet they got, their answers and the score worked out from them.
 *
 * @property int $id
 * @property int $ujian_id
 * @property int $siswa_id
 * @property int|null $kelas_id The class at the time of the exam.
 * @property string $paket
 * @property array<int|string, string|float|null>|null $jawaban Per question id (bank_soal) or number (mgmp).
 * @property array<int|string, float>|null $skor Per question id or number.
 * @property string|null $nilai 0–100; null until answers are entered (absent).
 * @property string|null $status_kelulusan 'lulus' | 'remedial' | null
 * @property string|null $ljk_image_path
 * @property array<string, mixed>|null $scan_metadata
 * @property Carbon|null $scanned_at
 * @property int|null $scanned_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ujian $ujian
 * @property-read Siswa $siswa
 * @property-read Kelas|null $kelas
 * @property-read User|null $scanner
 */
#[Fillable([
    'ujian_id', 'siswa_id', 'kelas_id', 'paket', 'jawaban', 'skor', 'nilai',
    'status_kelulusan', 'ljk_image_path', 'scan_metadata', 'scanned_at', 'scanned_by',
])]
class PesertaUjian extends Model
{
    public const string STATUS_LULUS = 'lulus';

    public const string STATUS_REMEDIAL = 'remedial';

    protected function casts(): array
    {
        return [
            'jawaban' => 'array',
            'skor' => 'array',
            'nilai' => 'decimal:2',
            'scan_metadata' => 'array',
            'scanned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }

    /**
     * @return BelongsTo<Ujian, $this>
     */
    public function ujian(): BelongsTo
    {
        return $this->belongsTo(Ujian::class);
    }

    /**
     * @return BelongsTo<Siswa, $this>
     */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Kelas, $this>
     */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }
}
