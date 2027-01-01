<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tingkat
 * @property string $jabatan
 * @property int|null $gtk_id
 * @property string|null $nama_manual
 * @property string|null $keterangan
 * @property int $urutan
 * @property bool $is_aktif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Gtk|null $gtk
 */
#[Fillable([
    'tingkat',
    'jabatan',
    'gtk_id',
    'nama_manual',
    'keterangan',
    'urutan',
    'is_aktif',
])]
class StrukturOrganigram extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
            'urutan' => 'integer',
            'is_aktif' => 'boolean',
        ];
    }

    /** @return BelongsTo<Gtk, $this> */
    public function gtk(): BelongsTo
    {
        return $this->belongsTo(Gtk::class);
    }

    public function namaTampil(): string
    {
        return $this->gtk?->nama ?: ($this->nama_manual ?: '-');
    }
}
