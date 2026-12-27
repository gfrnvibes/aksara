<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Proctor assignment and session minutes (Berita Acara) for a specific exam slot and room.
 *
 * @property int $id
 * @property int $jadwal_ujian_id
 * @property int $ruang_ujian_id
 * @property int|null $gtk_id
 * @property int|null $jumlah_hadir
 * @property int|null $jumlah_tidak_hadir
 * @property string|null $catatan_kejadian
 * @property Carbon|null $berita_acara_disahkan_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read JadwalUjian $jadwalUjian
 * @property-read RuangUjian $ruangUjian
 * @property-read Gtk|null $pengawas
 */
#[Fillable([
    'jadwal_ujian_id',
    'ruang_ujian_id',
    'gtk_id',
    'jumlah_hadir',
    'jumlah_tidak_hadir',
    'catatan_kejadian',
    'berita_acara_disahkan_at',
])]
class PengawasSesiUjian extends Model
{
    protected function casts(): array
    {
        return [
            'jumlah_hadir' => 'integer',
            'jumlah_tidak_hadir' => 'integer',
            'berita_acara_disahkan_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JadwalUjian, $this>
     */
    public function jadwalUjian(): BelongsTo
    {
        return $this->belongsTo(JadwalUjian::class);
    }

    /**
     * @return BelongsTo<RuangUjian, $this>
     */
    public function ruangUjian(): BelongsTo
    {
        return $this->belongsTo(RuangUjian::class);
    }

    /**
     * @return BelongsTo<Gtk, $this>
     */
    public function pengawas(): BelongsTo
    {
        return $this->belongsTo(Gtk::class, 'gtk_id');
    }
}
