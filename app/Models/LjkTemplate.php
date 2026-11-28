<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Calibration template for scanning generic/MGMP or Aksara-standard LJK answer sheets.
 *
 * @property int $id
 * @property string $nama
 * @property string $jenis 'aksara' | 'mgmp_umum'
 * @property array<string, mixed> $konfigurasi
 * @property int|null $user_id
 * @property bool $is_publik
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $pembuat
 */
#[Fillable(['nama', 'jenis', 'konfigurasi', 'user_id', 'is_publik'])]
class LjkTemplate extends Model
{
    public const string JENIS_AKSARA = 'aksara';

    public const string JENIS_MGMP_UMUM = 'mgmp_umum';

    protected function casts(): array
    {
        return [
            'konfigurasi' => 'array',
            'is_publik' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
