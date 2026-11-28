<?php

use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_presensis', function (Blueprint $table): void {
            $table->string('mode_presensi_kelas', 20)->default('konvensional')->after('wajib_foto');
            $table->string('mode_presensi_ibadah', 20)->default('konvensional')->after('mode_presensi_kelas');
            $table->string('jam_pulang_mulai', 5)->default('13:30')->after('mode_presensi_ibadah');
            $table->string('jam_pulang_jumat', 5)->default('09:30')->after('jam_pulang_mulai');
            $table->boolean('auto_alfa_aktif')->default(false)->after('jam_pulang_jumat');
        });

        Schema::table('presensi_siswas', function (Blueprint $table): void {
            $table->string('jam_masuk', 8)->nullable()->after('status');
            $table->string('jam_pulang', 8)->nullable()->after('jam_masuk');
            $table->string('metode_masuk', 20)->nullable()->after('jam_pulang');
            $table->string('metode_pulang', 20)->nullable()->after('metode_masuk');
        });

        Schema::create('jadwal_ibadahs', function (Blueprint $table): void {
            $table->id();
            $table->string('jenis', 40)->unique();
            $table->string('nama', 100);
            $table->json('hari_aktif');
            $table->string('jam_mulai', 5);
            $table->string('jam_selesai', 5);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        DB::table('jadwal_ibadahs')->insert([
            [
                'jenis' => 'sholat_berjamaah',
                'nama' => 'Sholat Dzuhur Berjamaah',
                'hari_aktif' => json_encode([1, 2, 3, 4, 6]),
                'jam_mulai' => '11:45',
                'jam_selesai' => '13:15',
                'aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'jenis' => 'sholat_duha',
                'nama' => 'Sholat Duha',
                'hari_aktif' => json_encode([1, 2, 3, 4, 5, 6]),
                'jam_mulai' => '06:45',
                'jam_selesai' => '07:30',
                'aktif' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Schema::create('pengecualian_ibadahs', function (Blueprint $table): void {
            $table->id();
            $table->date('tanggal');
            $table->string('jenis', 40);
            $table->boolean('ditiadakan')->default(true);
            $table->string('keterangan', 255)->nullable();
            $table->foreignIdFor(User::class, 'pencatat_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tanggal', 'jenis']);
        });

        Schema::create('presensi_ibadah_siswas', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(TahunAjaran::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Kelas::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Siswa::class)->constrained()->cascadeOnDelete();
            $table->date('tanggal')->index();
            $table->string('jenis', 40);
            $table->string('status', 20)->default('hadir');
            $table->string('waktu_tap', 8)->nullable();
            $table->string('metode', 20)->default('manual');
            $table->string('catatan', 255)->nullable();
            $table->foreignIdFor(User::class, 'pencatat_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tanggal', 'siswa_id', 'jenis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presensi_ibadah_siswas');
        Schema::dropIfExists('pengecualian_ibadahs');
        Schema::dropIfExists('jadwal_ibadahs');

        Schema::table('presensi_siswas', function (Blueprint $table): void {
            $table->dropColumn(['jam_masuk', 'jam_pulang', 'metode_masuk', 'metode_pulang']);
        });

        Schema::table('pengaturan_presensis', function (Blueprint $table): void {
            $table->dropColumn([
                'mode_presensi_kelas',
                'mode_presensi_ibadah',
                'jam_pulang_mulai',
                'jam_pulang_jumat',
                'auto_alfa_aktif',
            ]);
        });
    }
};
