<?php

namespace App\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\View\View;

class Dashboard extends BaseDashboard
{
    public function getHeader(): ?View
    {
        return view('filament.pages.dashboard-header', [
            'panels' => $this->daftarPanel(),
        ]);
    }

    /**
     * @return list<array{label: string, url: string, ikon: string}>
     */
    public function daftarPanel(): array
    {
        $user = Filament::auth()->user();
        if ($user === null) {
            return [];
        }

        $definisi = [
            'guru' => ['label' => 'Panel Guru', 'ikon' => 'heroicon-o-academic-cap'],
            'ujian' => ['label' => 'Panel Ujian', 'ikon' => 'heroicon-o-clipboard-document-check'],
            'bendahara' => ['label' => 'Panel Bendahara', 'ikon' => 'heroicon-o-banknotes'],
            'akreditasi' => ['label' => 'Panel Akreditasi', 'ikon' => 'heroicon-o-shield-check'],
        ];

        $hasil = [];
        foreach ($definisi as $id => $info) {
            $panel = Filament::getPanel($id);
            if ($user->canAccessPanel($panel)) {
                $hasil[] = [
                    'label' => $info['label'],
                    'url' => $panel->getUrl(),
                    'ikon' => $info['ikon'],
                ];
            }
        }

        return $hasil;
    }
}
