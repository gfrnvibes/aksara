<?php

namespace App\Enums;

use App\Services\Kurikulum\SkemaK13;
use App\Services\Kurikulum\SkemaMerdeka;
use App\Services\Kurikulum\SkemaPenilaian;
use Filament\Support\Contracts\HasLabel;

/**
 * The curriculum an academic year follows. A new curriculum is a new case plus its grading scheme; the
 * years already graded under another curriculum keep theirs.
 */
enum Kurikulum: string implements HasLabel
{
    case Merdeka = 'merdeka';
    case MerdekaKbc = 'merdeka_kbc';
    case K13 = 'k13';

    public function getLabel(): string
    {
        return match ($this) {
            self::Merdeka => 'Kurikulum Merdeka',
            self::MerdekaKbc => 'Kurikulum Merdeka Berbasis Cinta (KBC)',
            self::K13 => 'Kurikulum 2013 (K13)',
        };
    }

    /**
     * The curriculum new academic years follow.
     */
    public static function bawaan(): self
    {
        return self::Merdeka;
    }

    public function isBerbasisCinta(): bool
    {
        return $this === self::MerdekaKbc;
    }

    /**
     * Lima pilar Panca Cinta pada Kurikulum Berbasis Cinta (KBC) Kemenag.
     *
     * @return array<string, string>
     */
    public static function pancaCinta(): array
    {
        return [
            'Cinta Allah SWT & Rasul-Nya' => 'Menumbuhkan iman, ketakwaan, rasa syukur, dan akhlak mulia.',
            'Cinta Diri & Sesama' => 'Membangun empati, sikap anti-perundungan, toleransi, dan kolaborasi inklusif.',
            'Cinta Ilmu Pengetahuan' => 'Menumbuhkan rasa ingin tahu, berpikir kritis, dan semangat belajar sepanjang hayat.',
            'Cinta Lingkungan' => 'Menjaga kebersihan, kelestarian alam, dan tanggung jawab ekologis.',
            'Cinta Bangsa & Negeri' => 'Memperkuat moderasi beragama, persatuan, dan cinta tanah air.',
        ];
    }

    public function skema(): SkemaPenilaian
    {
        return match ($this) {
            self::Merdeka, self::MerdekaKbc => new SkemaMerdeka,
            self::K13 => new SkemaK13,
        };
    }
}
