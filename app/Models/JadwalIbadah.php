<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $jenis
 * @property string $nama
 * @property list<int> $hari_aktif
 * @property string $jam_mulai
 * @property string $jam_selesai
 * @property bool $aktif
 */
#[Guarded(['id'])]
class JadwalIbadah extends Model
{
    protected function casts(): array
    {
        return [
            'hari_aktif' => 'array',
            'aktif' => 'boolean',
        ];
    }
}
