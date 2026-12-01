<x-filament-panels::page>
    @livewire(\App\Filament\Bendahara\Widgets\StatistikKeuangan::class, ['mulai' => $periodeMulai, 'selesai' => $periodeSelesai], key('statistik-'.$periodeMulai.'-'.$periodeSelesai))
    @livewire(\App\Filament\Bendahara\Widgets\ArusKas::class, ['mulai' => $periodeMulai, 'selesai' => $periodeSelesai], key('arus-kas-'.$periodeMulai.'-'.$periodeSelesai))

    {{ $this->table }}
</x-filament-panels::page>
