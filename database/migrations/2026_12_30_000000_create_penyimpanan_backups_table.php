<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penyimpanan_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('nama', 100);
            $table->string('kode_disk', 60)->unique();
            $table->string('driver', 30);
            $table->text('konfigurasi');
            $table->boolean('is_aktif')->default(true);
            $table->timestamp('terakhir_diuji_at')->nullable();
            $table->string('status_uji', 20)->nullable();
            $table->text('pesan_uji')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penyimpanan_backups');
    }
};
