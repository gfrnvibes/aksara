<?php

namespace App\Filament\Guru\Widgets;

use App\Filament\Guru\Pages\BukuPiket;
use App\Filament\Guru\Pages\KehadiranGtk;
use App\Filament\Guru\Pages\PresensiKelas;
use App\Models\PresensiGtk;
use App\Models\User;
use App\Services\Harian\AksesHarian;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AksiHarian extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User || $user->gtk === null) {
            return [];
        }
        $hariIni = AksesHarian::hariIni();
        $status = PresensiGtk::query()->where('gtk_id', $user->gtk->id)->where('tanggal', $hariIni)->value('status');
        $riwayat = PresensiGtk::query()
            ->where('gtk_id', $user->gtk->id)
            ->where('tanggal', '>=', now()->subDays(6)->toDateString())
            ->pluck('status', 'tanggal');
        $chartKehadiran = collect(range(6, 0))
            ->map(fn (int $mundur): int => ($riwayat[now()->subDays($mundur)->toDateString()] ?? null) === 'hadir' ? 1 : 0)
            ->all();

        $stats = [
            Stat::make('Kehadiran saya', PresensiGtk::STATUS[$status] ?? 'Belum')
                ->description('Catat kehadiran GTK')
                ->descriptionIcon($status === 'hadir' ? 'heroicon-m-check-circle' : 'heroicon-m-clock')
                ->icon('heroicon-o-identification')
                ->color($status === 'hadir' ? 'success' : 'warning')
                ->chart($chartKehadiran)
                ->url(KehadiranGtk::getUrl()),
        ];
        if ($user->gtk->kelasPerwalian()->exists() || AksesHarian::piket($user, $hariIni)) {
            $stats[] = Stat::make('Presensi kelas', 'Isi Presensi')
                ->description('Kehadiran siswa harian')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->icon('heroicon-o-user-group')
                ->color('info')
                ->url(PresensiKelas::getUrl());
        }
        if (AksesHarian::piket($user, $hariIni)) {
            $stats[] = Stat::make('Piket hari ini', 'Catat Piket')
                ->description('Kelas kosong & izin')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('warning')
                ->url(BukuPiket::getUrl());
        }
        if ($user->canAccessPanel(Filament::getPanel('ujian'))) {
            $stats[] = Stat::make('Panel Ujian', 'Bank Soal')
                ->description('Kelola soal & ujian')
                ->descriptionIcon('heroicon-m-arrow-right')
                ->icon('heroicon-o-clipboard-document-check')
                ->color('success')
                ->url(Filament::getPanel('ujian')->getUrl());
        }

        return $stats;
    }
}
