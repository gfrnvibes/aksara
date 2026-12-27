<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum JenisPenilaian: string implements HasLabel
{
    case Sumatif = 'sumatif';
    case Sas = 'sas';

    public function getLabel(): string
    {
        return match ($this) {
            self::Sumatif => 'Sumatif',
            self::Sas => 'SAS',
        };
    }

    public function prefixSheet(): string
    {
        return match ($this) {
            self::Sumatif => 'SUM',
            self::Sas => 'SAS',
        };
    }
}
