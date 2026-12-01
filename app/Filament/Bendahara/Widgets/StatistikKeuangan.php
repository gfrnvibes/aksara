<?php

namespace App\Filament\Bendahara\Widgets;

use App\Filament\Bendahara\Pages\BukuKas;
use App\Filament\Bendahara\Pages\TagihanSiswa;
use App\Models\TransaksiKeuangan;
use App\Models\User;
use App\Services\Keuangan\LaporanKeuangan;
use App\Services\Keuangan\PencatatanKeuangan;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

class StatistikKeuangan extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected function getColumns(): int|array
    {
        return ['default' => 2, 'md' => 3, 'xl' => 6];
    }

    #[Locked]
    public string $mulai = '';

    #[Locked]
    public string $selesai = '';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->bolehLihatKeuangan();
    }

    protected function getStats(): array
    {
        PencatatanKeuangan::izinkanLihat();
        $laporan = app(LaporanKeuangan::class)->susun($this->mulai, $this->selesai);
        $rupiah = fn (string $key): string => 'Rp '.number_format($laporan[$key], 0, ',', '.');
        $kas = fn (?string $jenis = null): string => BukuKas::getUrl(['filters' => [
            'periode' => ['mulai' => $this->mulai, 'selesai' => $this->selesai],
            'status' => ['value' => 'sah'], 'jenis' => ['value' => $jenis],
        ]]);

        $harian = TransaksiKeuangan::query()->whereNull('dibatalkan_at')
            ->whereDate('tanggal', '>=', $this->mulai)->whereDate('tanggal', '<=', $this->selesai)
            ->selectRaw("date(tanggal) as hari, sum(case when jenis = 'pemasukan' then nominal else 0 end) as masuk, sum(case when jenis = 'pengeluaran' then nominal else 0 end) as keluar")
            ->groupByRaw('date(tanggal)')->orderBy('hari')->get();

        $chartMasuk = $harian->map(fn (TransaksiKeuangan $t): float => (float) $t->getAttribute('masuk'))->all();
        $chartKeluar = $harian->map(fn (TransaksiKeuangan $t): float => (float) $t->getAttribute('keluar'))->all();

        return [
            Stat::make('Saldo Awal', $rupiah('saldoAwal'))->icon(Heroicon::OutlinedWallet)->description('Saldo sebelum periode terpilih')->descriptionIcon(Heroicon::OutlinedClock)->color('info')->extraAttributes(['class' => 'keuangan-stat keuangan-stat-saldo']),
            Stat::make('Pemasukan', $rupiah('pemasukan'))->icon(Heroicon::OutlinedArrowDownLeft)->description('Lihat pemasukan periode ini')->descriptionIcon(Heroicon::OutlinedArrowRight)->color('success')->chart($chartMasuk ?: null)->url($kas('pemasukan'))->extraAttributes(['class' => 'keuangan-stat keuangan-stat-masuk']),
            Stat::make('Pengeluaran', $rupiah('pengeluaran'))->icon(Heroicon::OutlinedArrowUpRight)->description('Lihat pengeluaran periode ini')->descriptionIcon(Heroicon::OutlinedArrowRight)->color('warning')->chart($chartKeluar ?: null)->url($kas('pengeluaran'))->extraAttributes(['class' => 'keuangan-stat keuangan-stat-keluar']),
            Stat::make('Saldo Akhir', $rupiah('saldoAkhir'))->icon(Heroicon::OutlinedBanknotes)->description('Saldo awal + masuk - keluar')->descriptionIcon(Heroicon::OutlinedScale)->color($laporan['saldoAkhir'] < 0 ? 'danger' : 'info')->chart([$laporan['saldoAwal'], $laporan['saldoAkhir']])->url($kas())->extraAttributes(['class' => 'keuangan-stat '.($laporan['saldoAkhir'] < 0 ? 'keuangan-stat-sisa' : 'keuangan-stat-saldo')]),
            Stat::make('Sisa Tagihan', $rupiah('piutang'))->icon(Heroicon::OutlinedExclamationCircle)->description('Belum lunas, semua periode')->descriptionIcon(Heroicon::OutlinedArrowRight)->color('danger')->url(TagihanSiswa::getUrl())->extraAttributes(['class' => 'keuangan-stat keuangan-stat-sisa']),
            Stat::make('Transaksi Dibatalkan', $laporan['pembatalan'])->icon(Heroicon::OutlinedArrowUturnLeft)->description('Tidak dihitung dalam saldo')->descriptionIcon(Heroicon::OutlinedXCircle)->color($laporan['pembatalan'] > 0 ? 'warning' : 'gray')->extraAttributes(['class' => 'keuangan-stat keuangan-stat-keluar']),
        ];
    }
}
