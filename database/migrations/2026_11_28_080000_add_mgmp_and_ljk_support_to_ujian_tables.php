<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujians', function (Blueprint $table) {
            $table->string('sumber_soal', 20)->default('bank_soal')->after('nama');
            $table->foreignId('kegiatan_ujian_id')->nullable()->after('tahun_ajaran_id')->constrained('kegiatan_ujians')->nullOnDelete();
            $table->unsignedTinyInteger('kkm')->default(75)->after('jumlah_paket');
            $table->json('struktur_soal')->nullable()->after('petunjuk');
            $table->string('naskah_path')->nullable()->after('struktur_soal');
            $table->json('kunci_jawaban')->nullable()->after('naskah_path');
            $table->string('status_kunci', 20)->default('belum')->after('kunci_jawaban');
        });

        Schema::table('peserta_ujians', function (Blueprint $table) {
            $table->string('status_kelulusan', 20)->nullable()->after('nilai');
            $table->string('ljk_image_path')->nullable()->after('status_kelulusan');
            $table->json('scan_metadata')->nullable()->after('ljk_image_path');
            $table->timestamp('scanned_at')->nullable()->after('scan_metadata');
            $table->foreignId('scanned_by')->nullable()->after('scanned_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('ljk_templates', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('jenis', 20)->default('mgmp_umum');
            $table->json('konfigurasi');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_publik')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ljk_templates');

        Schema::table('peserta_ujians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scanned_by');
            $table->dropColumn(['status_kelulusan', 'ljk_image_path', 'scan_metadata', 'scanned_at']);
        });

        Schema::table('ujians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kegiatan_ujian_id');
            $table->dropColumn(['sumber_soal', 'kkm', 'struktur_soal', 'naskah_path', 'kunci_jawaban', 'status_kunci']);
        });
    }
};
