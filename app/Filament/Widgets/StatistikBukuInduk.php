<?php

namespace App\Filament\Widgets;

use App\Enums\JenisKelamin;
use App\Enums\Semester;
use App\Enums\StatusSiswa;
use App\Filament\Resources\MutasiSiswas\MutasiSiswaResource;
use App\Filament\Resources\Rapors\RaporResource;
use App\Filament\Resources\Siswas\SiswaResource;
use App\Models\MutasiSiswa;
use App\Models\Rapor;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatistikBukuInduk extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    public static function canView(): bool
    {
        return Filament::auth()->user()?->can('viewAny', Siswa::class) ?? false;
    }

    protected function getStats(): array
    {
        $tahunAjaranAktif = TahunAjaran::query()->where('is_aktif', true)->first();
        $semester = Semester::berdasarkanTanggal(now());

        $perJenisKelamin = Siswa::query()
            ->where('status', StatusSiswa::Aktif)
            ->toBase()
            ->selectRaw('jenis_kelamin, count(*) as jumlah')
            ->groupBy('jenis_kelamin')
            ->pluck('jumlah', 'jenis_kelamin');

        $jumlahAktif = (int) $perJenisKelamin->sum();
        $jumlahLaki = (int) ($perJenisKelamin[JenisKelamin::LakiLaki->value] ?? 0);
        $jumlahPerempuan = (int) ($perJenisKelamin[JenisKelamin::Perempuan->value] ?? 0);

        $raporSemesterIni = $tahunAjaranAktif
            ? Rapor::query()->milikSiswaAktif()->whereBelongsTo($tahunAjaranAktif)->where('semester', $semester)->count()
            : 0;

        $jumlahAlumni = Siswa::query()->where('status', StatusSiswa::Lulus)->count();
        $jumlahMutasi = $tahunAjaranAktif ? MutasiSiswa::query()->whereBelongsTo($tahunAjaranAktif)->count() : 0;

        return [
            Stat::make('Siswa Aktif', $jumlahAktif)
                ->description("L {$jumlahLaki} · P {$jumlahPerempuan}")
                ->descriptionIcon('heroicon-m-user-group')
                ->icon('heroicon-o-user-group')
                ->color('success')
                ->chart([$jumlahLaki, $jumlahPerempuan, $jumlahAktif])
                ->url(SiswaResource::getUrl()),
            Stat::make('Alumni (Lulus)', $jumlahAlumni)
                ->description('Total lulusan tercatat')
                ->descriptionIcon('heroicon-m-academic-cap')
                ->icon('heroicon-o-academic-cap')
                ->color('info')
                ->chart([0, $jumlahAlumni])
                ->url(SiswaResource::getUrl()),
            Stat::make('Rapor Semester Ini', "{$raporSemesterIni} / {$jumlahAktif}")
                ->description($tahunAjaranAktif ? "{$tahunAjaranAktif->nama} · {$semester->getLabel()}" : 'Belum ada tahun ajaran aktif')
                ->descriptionIcon($jumlahAktif > 0 && $raporSemesterIni >= $jumlahAktif ? 'heroicon-m-check-badge' : 'heroicon-m-clock')
                ->color($jumlahAktif > 0 && $raporSemesterIni >= $jumlahAktif ? 'success' : 'warning')
                ->icon('heroicon-o-document-chart-bar')
                ->chart([0, $raporSemesterIni, $jumlahAktif])
                ->url(RaporResource::getUrl()),
            Stat::make('Mutasi Tahun Ajaran Ini', $jumlahMutasi)
                ->description('Pindah masuk, pindah keluar, dan keluar')
                ->descriptionIcon('heroicon-m-arrows-right-left')
                ->icon('heroicon-o-arrows-right-left')
                ->color($jumlahMutasi > 0 ? 'danger' : 'info')
                ->chart([0, $jumlahMutasi])
                ->url(MutasiSiswaResource::getUrl()),
        ];
    }
}
