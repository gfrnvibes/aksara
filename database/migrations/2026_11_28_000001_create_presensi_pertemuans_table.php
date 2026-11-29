<?php

use App\Models\JurnalMengajar;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presensi_pertemuans', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(JurnalMengajar::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(TahunAjaran::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Kelas::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(MataPelajaran::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Siswa::class)->constrained()->cascadeOnDelete();
            $table->date('tanggal')->index();
            $table->string('status', 25)->default('hadir');
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->unique(['jurnal_mengajar_id', 'siswa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presensi_pertemuans');
    }
};
