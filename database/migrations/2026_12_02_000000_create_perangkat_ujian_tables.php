<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kegiatan_ujians', function (Blueprint $table): void {
            $table->longText('program_kerja')->nullable()->after('catatan_kartu');
            $table->longText('tata_tertib_peserta')->nullable()->after('program_kerja');
            $table->longText('tata_tertib_pengawas')->nullable()->after('tata_tertib_peserta');
            $table->longText('evaluasi_pelaksanaan')->nullable()->after('tata_tertib_pengawas');
        });

        Schema::create('panitia_ujians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('kegiatan_ujian_id')->constrained('kegiatan_ujians')->cascadeOnDelete();
            $table->foreignId('gtk_id')->constrained('gtks')->cascadeOnDelete();
            $table->string('jabatan', 100);
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->timestamps();

            $table->unique(['kegiatan_ujian_id', 'gtk_id']);
        });

        Schema::create('jadwal_ujians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('kegiatan_ujian_id')->constrained('kegiatan_ujians')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('jam_mulai', 10);
            $table->string('jam_selesai', 10);
            $table->string('nama_mapel');
            $table->foreignId('ujian_id')->nullable()->constrained('ujians')->nullOnDelete();
            $table->unsignedTinyInteger('tingkat')->nullable();
            $table->boolean('is_istirahat')->default(false);
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->timestamps();
        });

        Schema::create('pengawas_sesi_ujians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jadwal_ujian_id')->constrained('jadwal_ujians')->cascadeOnDelete();
            $table->foreignId('ruang_ujian_id')->constrained('ruang_ujians')->cascadeOnDelete();
            $table->foreignId('gtk_id')->nullable()->constrained('gtks')->nullOnDelete();
            $table->unsignedSmallInteger('jumlah_hadir')->nullable();
            $table->unsignedSmallInteger('jumlah_tidak_hadir')->nullable();
            $table->text('catatan_kejadian')->nullable();
            $table->timestamp('berita_acara_disahkan_at')->nullable();
            $table->timestamps();

            $table->unique(['jadwal_ujian_id', 'ruang_ujian_id']);
            $table->unique(['jadwal_ujian_id', 'gtk_id']);
        });

        Schema::create('buku_tamu_ujians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('kegiatan_ujian_id')->constrained('kegiatan_ujians')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('nama_tamu');
            $table->string('jabatan_instansi')->nullable();
            $table->text('keperluan_catatan');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buku_tamu_ujians');
        Schema::dropIfExists('pengawas_sesi_ujians');
        Schema::dropIfExists('jadwal_ujians');
        Schema::dropIfExists('panitia_ujians');

        Schema::table('kegiatan_ujians', function (Blueprint $table): void {
            $table->dropColumn([
                'program_kerja',
                'tata_tertib_peserta',
                'tata_tertib_pengawas',
                'evaluasi_pelaksanaan',
            ]);
        });
    }
};
