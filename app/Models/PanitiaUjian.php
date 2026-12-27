<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Exam committee member assigned to an exam activity.
 *
 * @property int $id
 * @property int $kegiatan_ujian_id
 * @property int $gtk_id
 * @property string $jabatan
 * @property int $urutan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read KegiatanUjian $kegiatanUjian
 * @property-read Gtk $gtk
 */
#[Fillable(['kegiatan_ujian_id', 'gtk_id', 'jabatan', 'urutan'])]
class PanitiaUjian extends Model
{
    /**
     * @return BelongsTo<KegiatanUjian, $this>
     */
    public function kegiatanUjian(): BelongsTo
    {
        return $this->belongsTo(KegiatanUjian::class);
    }

    /**
     * @return BelongsTo<Gtk, $this>
     */
    public function gtk(): BelongsTo
    {
        return $this->belongsTo(Gtk::class);
    }
}
