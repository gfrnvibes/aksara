<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class ResetDemoCommand extends Command
{
    protected $signature = 'aksara:reset-demo {--force : Jalankan tanpa konfirmasi interaktif}';

    protected $description = 'Reset ulang database lingkungan demo dan isi kembali data contoh (hanya berjalan jika APP_DEMO=true).';

    public function handle(): int
    {
        if (! config('app.demo')) {
            $this->error('Perintah ini ditolak: APP_DEMO tidak aktif. Reset demo hanya boleh dijalankan di lingkungan demo.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Semua data demo akan dihapus dan diisi ulang dari DemoSeeder. Lanjutkan?')) {
            return self::SUCCESS;
        }

        $this->info('Mereset database demo...');

        // Izinkan perintah destruktif hanya selama proses reset demo ini berlangsung.
        DB::prohibitDestructiveCommands(false);

        try {
            $exitMigrate = Artisan::call('migrate:fresh', ['--force' => true], $this->output);
            if ($exitMigrate !== self::SUCCESS) {
                return self::FAILURE;
            }

            $exitSeed = Artisan::call('db:seed', [
                '--class' => DemoSeeder::class,
                '--force' => true,
            ], $this->output);

            if ($exitSeed !== self::SUCCESS) {
                return self::FAILURE;
            }
        } finally {
            DB::prohibitDestructiveCommands(app()->isProduction());
        }

        $this->info('Database demo berhasil direset dan diisi ulang.');

        return self::SUCCESS;
    }
}
