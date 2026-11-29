<?php

namespace App\Models;

use App\Models\Concerns\TanggalHarian;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property bool $ditiadakan
 * @property string|null $keterangan
 * @property int|null $pencatat_id
 */
#[Guarded(['id'])]
class PengecualianIbadah extends Model
{
    use TanggalHarian;

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'ditiadakan' => 'boolean',
        ];
    }
}
