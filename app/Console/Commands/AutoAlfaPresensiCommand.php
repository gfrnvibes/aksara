<?php

namespace App\Console\Commands;

use App\Services\Harian\AksesHarian;
use App\Services\Harian\PresensiIbadahService;
use Illuminate\Console\Command;

class AutoAlfaPresensiCommand extends Command
{
    protected $signature = 'aksara:auto-alfa-presensi {--tanggal=} {--paksa}';

    protected $description = 'Menandai siswa yang belum memiliki presensi di akhir hari sebagai alpa secara terkontrol (melewati libur dan sesi ibadah tanpa aktivitas).';

    public function handle(PresensiIbadahService $service): int
    {
        $tanggal = (string) ($this->option('tanggal') ?: AksesHarian::hariIni());
        $paksa = (bool) $this->option('paksa');

        $hasil = $service->prosesAutoAlfa($tanggal, null, $paksa);

        if ($hasil['dilewati'] !== null) {
            $this->info("Dilewati ({$tanggal}): {$hasil['dilewati']}");

            return self::SUCCESS;
        }

        $this->info("Auto-alfa {$tanggal}: {$hasil['kelas_alpa']} presensi kelas, {$hasil['ibadah_alpa']} presensi ibadah.");

        return self::SUCCESS;
    }
}
