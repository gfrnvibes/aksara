<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siswas', function (Blueprint $table): void {
            $table->string('rdm_id', 255)->nullable()->after('nisn')->index();
        });

        Schema::table('tahun_ajarans', function (Blueprint $table): void {
            $table->unsignedTinyInteger('bobot_sumatif')->default(50)->after('kurikulum');
            $table->unsignedTinyInteger('bobot_sas')->default(50)->after('bobot_sumatif');
        });

        Schema::create('penilaian_mapels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tahun_ajaran_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->foreignId('kelas_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mata_pelajaran_id')->constrained()->cascadeOnDelete();
            $table->string('jenis', 16); // sumatif | sas
            $table->unsignedTinyInteger('nomor')->default(1); // 1..15 for sumatif, 1 for sas
            $table->text('materi')->nullable();
            $table->unsignedTinyInteger('kktp')->nullable();
            $table->timestamps();

            $table->unique(
                ['tahun_ajaran_id', 'semester', 'kelas_id', 'mata_pelajaran_id', 'jenis', 'nomor'],
                'penilaian_mapels_slot_unique',
            );
        });

        Schema::create('detail_nilai_siswas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('penilaian_mapel_id')->constrained('penilaian_mapels')->cascadeOnDelete();
            $table->foreignId('siswa_id')->constrained('siswas')->cascadeOnDelete();
            $table->unsignedTinyInteger('nilai')->nullable();
            $table->timestamps();

            $table->unique(['penilaian_mapel_id', 'siswa_id'], 'detail_nilai_siswas_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_nilai_siswas');
        Schema::dropIfExists('penilaian_mapels');

        Schema::table('tahun_ajarans', function (Blueprint $table): void {
            $table->dropColumn(['bobot_sumatif', 'bobot_sas']);
        });

        Schema::table('siswas', function (Blueprint $table): void {
            $table->dropIndex(['rdm_id']);
            $table->dropColumn('rdm_id');
        });
    }
};
