<?php

namespace App\Models;

use App\Enums\Hari;
use App\Enums\Semester;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tahun_ajaran_id
 * @property Semester|null $semester
 * @property Hari $hari
 * @property int $gtk_id
 * @property string|null $catatan
 * @property bool $aktif
 * @property-read TahunAjaran $tahunAjaran
 * @property-read Gtk $gtk
 */
#[Guarded(['id'])]
class JadwalPiketMingguan extends Model
{
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'hari' => Hari::class,
            'aktif' => 'boolean',
        ];
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    /** @return BelongsTo<Gtk, $this> */
    public function gtk(): BelongsTo
    {
        return $this->belongsTo(Gtk::class);
    }
}
