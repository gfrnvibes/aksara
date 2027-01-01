<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gtks', function (Blueprint $table): void {
            $table->string('foto', 255)->nullable()->after('nama');
        });

        Schema::create('pengaturan_websites', function (Blueprint $table): void {
            $table->id();
            $table->string('nama', 255)->nullable();
            $table->string('nama_singkat', 100)->nullable();
            $table->string('jenjang', 100)->nullable();
            $table->string('wilayah', 255)->nullable();
            $table->string('slogan', 255)->nullable();
            $table->string('npsn', 50)->nullable();
            $table->string('akreditasi', 50)->nullable();
            $table->text('tentang')->nullable();
            $table->text('visi')->nullable();
            $table->json('misi')->nullable();
            $table->text('alamat')->nullable();
            $table->string('telepon', 100)->nullable();
            $table->string('whatsapp', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('peta', 500)->nullable();
            $table->string('instagram', 255)->nullable();
            $table->string('facebook', 255)->nullable();
            $table->string('youtube', 255)->nullable();
            $table->string('tiktok', 255)->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
        });

        Schema::create('struktur_organigrams', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('tingkat')->default(2);
            $table->string('jabatan', 150);
            $table->foreignId('gtk_id')->nullable()->constrained('gtks')->nullOnDelete();
            $table->string('nama_manual', 150)->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('struktur_organigrams');
        Schema::dropIfExists('pengaturan_websites');

        Schema::table('gtks', function (Blueprint $table): void {
            $table->dropColumn('foto');
        });
    }
};
